<?php

use App\Actions\Taller\AddOrdenItemAction;
use App\Enums\EstadoGastoOperativo;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\MetodoPago;
use App\Enums\OrigenOrden;
use App\Enums\TasaIva;
use App\Enums\TipoLiquidacionSalario;
use App\Models\CatalogoServicio;
use App\Models\CategoriaGasto;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\GastoOperativo;
use App\Models\LiquidacionSalario;
use App\Models\Orden;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use App\Services\IvaCalculatorService;
use App\Services\ProfitReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing reports or refreshing dashboard cache', function () {
    $this->get(route('reportes.index'))->assertRedirect(route('login'));
    $this->get(route('reportes.utilidad'))->assertRedirect(route('login'));
    $this->get(route('reportes.taller'))->assertRedirect(route('login'));
    $this->get(route('reportes.iva'))->assertRedirect(route('login'));
    $this->post(route('dashboard.refresh-cache'))->assertRedirect(route('login'));
});

test('profit report calculates real profit using historical frozen cost even after product cost increases', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    // 1. Producto original: Cubierta 195/65 R15 con costo 200.000 Gs y precio 350.000 Gs
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubierta Pirelli 195/65 R15',
        'medida_cubierta' => '195/65 R15',
        'costo_unitario_actual' => 200000,
        'precio_venta_sugerido' => 350000,
        'tasa_iva' => TasaIva::Iva10,
        'stock_actual' => 10,
    ]);

    // 2. Crear orden completada donde se compran 2 cubiertas
    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OP-2026-TEST01',
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => OrigenOrden::Taller,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'created_by' => $user->id,
    ]);

    /** @var AddOrdenItemAction $addItemAction */
    $addItemAction = app(AddOrdenItemAction::class);

    // Agregar 2 cubiertas a 350.000 c/u -> Venta = 700.000, Costo congelado = 2 * 200.000 = 400.000
    $addItemAction->execute($tenant->id, $orden, [
        'tipo_item' => 'producto',
        'producto_id' => $producto->id,
        'cantidad' => 2,
        'precio_unitario_con_iva' => 350000,
    ]);

    $orden->refresh();
    expect((float) $orden->costo_total_historico)->toBe(400000.0)
        ->and((float) $orden->total_general)->toBe(700000.0);

    // 3. CAMBIO DE COSTO POR INFLACIÓN / PROVEEDOR
    // El distribuidor sube el costo a 300.000 Gs
    $producto->update(['costo_unitario_actual' => 300000]);

    // 4. Generar reporte mensual de utilidad
    /** @var ProfitReportService $profitService */
    $profitService = app(ProfitReportService::class);
    $report = $profitService->generateProfitReport($tenant->id, [
        'fecha_desde' => now()->startOfMonth()->toDateString(),
        'fecha_hasta' => now()->endOfDay()->toDateString(),
        'con_iva' => true,
    ]);

    // HITO DE VALIDACIÓN:
    // El CMV reportado debe ser estrictamente 400.000 Gs (el congelado en la venta),
    // y NO 600.000 Gs (2 * 300.000 costo actual).
    expect($report['resumen']['cmv_total'])->toBe(400000.0)
        ->and($report['resumen']['ingresos_totales'])->toBe(700000.0)
        ->and($report['resumen']['utilidad_bruta'])->toBe(300000.0) // 700.000 - 400.000
        ->and($report['resumen']['margen_bruto_porcentaje'])->toBe(42.86);
});

test('profit report calculates complete formula: Ingresos - CMV - Gastos Operativos - Sueldos = Utilidad Neta Real', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);
    $empleado = Empleado::factory()->create(['tenant_id' => $tenant->id]);

    // 1. Ingresos: Orden completada por 1.000.000 Gs con CMV = 400.000 Gs
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'costo_unitario_actual' => 400000,
        'precio_venta_sugerido' => 1000000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OP-2026-TEST02',
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => OrigenOrden::Taller,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'created_by' => $user->id,
    ]);

    app(AddOrdenItemAction::class)->execute($tenant->id, $orden, [
        'tipo_item' => 'producto',
        'producto_id' => $producto->id,
        'cantidad' => 1,
        'precio_unitario_con_iva' => 1000000,
    ]);

    // 2. Gastos Operativos: 150.000 Gs
    $catGasto = CategoriaGasto::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Insumos Taller']);
    GastoOperativo::create([
        'tenant_id' => $tenant->id,
        'categoria_gasto_id' => $catGasto->id,
        'fecha_gasto' => now()->format('Y-m-d'),
        'descripcion' => 'Plomos de balanceo',
        'tasa_iva' => 10,
        'monto_total' => 150000,
        'monto_neto_sin_iva' => 136363.64,
        'monto_iva_credito' => 13636.36,
        'metodo_pago' => MetodoPago::Efectivo,
        'estado' => EstadoGastoOperativo::Registrado,
        'created_by' => $user->id,
    ]);

    // 3. Sueldos: 200.000 Gs
    LiquidacionSalario::create([
        'tenant_id' => $tenant->id,
        'empleado_id' => $empleado->id,
        'periodo_anio' => now()->year,
        'periodo_mes' => now()->month,
        'tipo' => TipoLiquidacionSalario::Adelanto,
        'fecha_pago' => now()->format('Y-m-d'),
        'monto' => 200000,
        'metodo_pago' => MetodoPago::Efectivo,
        'created_by' => $user->id,
    ]);

    /** @var ProfitReportService $profitService */
    $profitService = app(ProfitReportService::class);
    $report = $profitService->generateProfitReport($tenant->id, [
        'fecha_desde' => now()->startOfMonth()->toDateString(),
        'fecha_hasta' => now()->endOfDay()->toDateString(),
        'con_iva' => true,
    ]);

    // FÓRMULA MATEMÁTICA ESTRICTA:
    // Ingresos: 1.000.000
    // CMV: 400.000
    // Utilidad Bruta: 1.000.000 - 400.000 = 600.000
    // Gastos Operativos: 150.000
    // Sueldos: 200.000
    // Utilidad Neta Real: 600.000 - 150.000 - 200.000 = 250.000 Gs
    expect($report['resumen']['ingresos_totales'])->toBe(1000000.0)
        ->and($report['resumen']['cmv_total'])->toBe(400000.0)
        ->and($report['resumen']['utilidad_bruta'])->toBe(600000.0)
        ->and($report['resumen']['gastos_operativos_totales'])->toBe(150000.0)
        ->and($report['resumen']['sueldos_totales'])->toBe(200000.0)
        ->and($report['resumen']['utilidad_neta'])->toBe(250000.0)
        ->and($report['resumen']['margen_neto_porcentaje'])->toBe(25.0);
});

test('conmutador Con IVA vs Sin IVA calculates gross vs net bases correctly', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    // Orden con 1 ítem a 1.100.000 Gs (IVA 10% = 100.000, Neto = 1.000.000), CMV = 300.000
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'costo_unitario_actual' => 300000,
        'precio_venta_sugerido' => 1100000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OP-IVA-TEST',
        'cliente_id' => $cliente->id,
        'origen' => OrigenOrden::Mostrador,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'created_by' => $user->id,
    ]);

    app(AddOrdenItemAction::class)->execute($tenant->id, $orden, [
        'tipo_item' => 'producto',
        'producto_id' => $producto->id,
        'cantidad' => 1,
        'precio_unitario_con_iva' => 1100000,
    ]);

    // Gasto de 220.000 Gs con IVA (Neto = 200.000, IVA Crédito = 20.000)
    $catGasto = CategoriaGasto::factory()->create(['tenant_id' => $tenant->id]);
    GastoOperativo::create([
        'tenant_id' => $tenant->id,
        'categoria_gasto_id' => $catGasto->id,
        'fecha_gasto' => now()->format('Y-m-d'),
        'descripcion' => 'Gasto de Luz',
        'tasa_iva' => 10,
        'monto_total' => 220000,
        'monto_neto_sin_iva' => 200000,
        'monto_iva_credito' => 20000,
        'metodo_pago' => MetodoPago::Efectivo,
        'estado' => EstadoGastoOperativo::Registrado,
        'created_by' => $user->id,
    ]);

    /** @var ProfitReportService $profitService */
    $profitService = app(ProfitReportService::class);

    // Modo 1: CON IVA
    $reporteConIva = $profitService->generateProfitReport($tenant->id, ['con_iva' => true]);
    expect($reporteConIva['resumen']['ingresos_totales'])->toBe(1100000.0)
        ->and($reporteConIva['resumen']['cmv_total'])->toBe(300000.0)
        ->and($reporteConIva['resumen']['utilidad_bruta'])->toBe(800000.0) // 1.100.000 - 300.000
        ->and($reporteConIva['resumen']['gastos_operativos_totales'])->toBe(220000.0)
        ->and($reporteConIva['resumen']['utilidad_neta'])->toBe(580000.0); // 800.000 - 220.000

    // Modo 2: SIN IVA
    $reporteSinIva = $profitService->generateProfitReport($tenant->id, ['con_iva' => false]);
    expect($reporteSinIva['resumen']['ingresos_totales'])->toBe(1000000.0) // Neto sin IVA
        ->and($reporteSinIva['resumen']['cmv_total'])->toBe(300000.0)
        ->and($reporteSinIva['resumen']['utilidad_bruta'])->toBe(700000.0) // 1.000.000 - 300.000
        ->and($reporteSinIva['resumen']['gastos_operativos_totales'])->toBe(200000.0) // Neto sin IVA
        ->and($reporteSinIva['resumen']['utilidad_neta'])->toBe(500000.0); // 700.000 - 200.000
});

test('calculateFiscalSummary calculates tax debit, credit, and technical balance correctly', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    // Venta con IVA 10% (Subtotal 1.100.000 -> Débito = 100.000, Gravado = 1.000.000)
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'costo_unitario_actual' => 200000,
        'precio_venta_sugerido' => 1100000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OP-FISCAL-TEST',
        'cliente_id' => $cliente->id,
        'origen' => OrigenOrden::CajaRapida,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'created_by' => $user->id,
    ]);

    app(AddOrdenItemAction::class)->execute($tenant->id, $orden, [
        'tipo_item' => 'producto',
        'producto_id' => $producto->id,
        'cantidad' => 1,
        'precio_unitario_con_iva' => 1100000,
    ]);

    // Gasto con Crédito Fiscal de 30.000
    $catGasto = CategoriaGasto::factory()->create(['tenant_id' => $tenant->id]);
    GastoOperativo::create([
        'tenant_id' => $tenant->id,
        'categoria_gasto_id' => $catGasto->id,
        'fecha_gasto' => now()->format('Y-m-d'),
        'descripcion' => 'Gasto de Mantenimiento',
        'tasa_iva' => 10,
        'monto_total' => 330000,
        'monto_neto_sin_iva' => 300000,
        'monto_iva_credito' => 30000,
        'metodo_pago' => MetodoPago::Efectivo,
        'estado' => EstadoGastoOperativo::Registrado,
        'created_by' => $user->id,
    ]);

    /** @var IvaCalculatorService $ivaService */
    $ivaService = app(IvaCalculatorService::class);
    $fiscal = $ivaService->calculateFiscalSummary(
        $tenant->id,
        now()->startOfMonth()->toDateString(),
        now()->endOfDay()->toDateString()
    );

    // Débito = 100.000, Crédito = 30.000, Saldo = 70.000 a pagar
    expect($fiscal['debito_fiscal']['iva_10'])->toBe(100000.0)
        ->and($fiscal['debito_fiscal']['total_debito'])->toBe(100000.0)
        ->and($fiscal['credito_fiscal']['gastos_iva'])->toBe(30000.0)
        ->and($fiscal['credito_fiscal']['total_credito'])->toBe(30000.0)
        ->and($fiscal['saldo_tecnico'])->toBe(70000.0)
        ->and($fiscal['estado_saldo'])->toBe('a_pagar');
});

test('workshop analytics returns frequent clients, top services, and tire rotation', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $clienteA = Cliente::factory()->create(['tenant_id' => $tenant->id, 'nombre_razon_social' => 'Flota Camiones SRL']);
    $clienteB = Cliente::factory()->create(['tenant_id' => $tenant->id, 'nombre_razon_social' => 'Particular Juan']);

    $servicioAlineacion = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Alineación Láser 3D',
        'precio_base' => 120000,
        'costo_operativo_estimado' => 10000,
    ]);

    $cubierta16 = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Pirelli 205/55 R16',
        'medida_cubierta' => '205/55 R16',
        'costo_unitario_actual' => 350000,
        'precio_venta_sugerido' => 500000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    // Orden 1: Cliente A compra 4 cubiertas 205/55 R16 y 1 alineación
    $orden1 = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OP-WORKSHOP-1',
        'cliente_id' => $clienteA->id,
        'origen' => OrigenOrden::Taller,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'created_by' => $user->id,
    ]);

    /** @var AddOrdenItemAction $addItemAction */
    $addItemAction = app(AddOrdenItemAction::class);

    $addItemAction->execute($tenant->id, $orden1, [
        'tipo_item' => 'producto',
        'producto_id' => $cubierta16->id,
        'cantidad' => 4,
        'precio_unitario_con_iva' => 500000,
    ]);

    $addItemAction->execute($tenant->id, $orden1, [
        'tipo_item' => 'servicio',
        'catalogo_servicio_id' => $servicioAlineacion->id,
        'cantidad' => 1,
        'precio_unitario_con_iva' => 120000,
    ]);

    // Orden 2: Cliente A hace otra alineación
    $orden2 = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OP-WORKSHOP-2',
        'cliente_id' => $clienteA->id,
        'origen' => OrigenOrden::Taller,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'created_by' => $user->id,
    ]);

    $addItemAction->execute($tenant->id, $orden2, [
        'tipo_item' => 'servicio',
        'catalogo_servicio_id' => $servicioAlineacion->id,
        'cantidad' => 1,
        'precio_unitario_con_iva' => 120000,
    ]);

    /** @var ProfitReportService $profitService */
    $profitService = app(ProfitReportService::class);
    $analytics = $profitService->getWorkshopAnalytics($tenant->id);

    // 1. Clientes frecuentes: Cliente A debe ser el #1 con 2 visitas
    expect($analytics['clientes_frecuentes'])->not->toBeEmpty()
        ->and($analytics['clientes_frecuentes'][0]['cliente_id'])->toBe($clienteA->id)
        ->and($analytics['clientes_frecuentes'][0]['total_visitas'])->toBe(2);

    // 2. Ranking de servicios: Alineación con 2 ejecuciones
    expect($analytics['ranking_servicios'])->not->toBeEmpty()
        ->and($analytics['ranking_servicios'][0]['servicio_id'])->toBe($servicioAlineacion->id)
        ->and((float) $analytics['ranking_servicios'][0]['total_cantidad'])->toBe(2.0);

    // 3. Rotación de cubiertas: 205/55 R16 con 4 unidades
    expect($analytics['rotacion_cubiertas'])->not->toBeEmpty()
        ->and($analytics['rotacion_cubiertas'][0]['medida_cubierta'])->toBe('205/55 R16')
        ->and((float) $analytics['rotacion_cubiertas'][0]['total_cubiertas_vendidas'])->toBe(4.0);
});

test('dashboard kpis calculate today sales, workshop progress, receivables and low stock', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    // Orden completada hoy por 500.000 Gs
    Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OP-TODAY-01',
        'cliente_id' => $cliente->id,
        'origen' => OrigenOrden::Mostrador,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'total_general' => 500000,
        'saldo_pendiente' => 0,
        'created_by' => $user->id,
    ]);

    // Orden en proceso en taller
    Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OP-TALLER-ACTIVE',
        'cliente_id' => $cliente->id,
        'origen' => OrigenOrden::Taller,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::EnProceso,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'total_general' => 300000,
        'saldo_pendiente' => 300000,
        'created_by' => $user->id,
    ]);

    // Producto bajo stock
    Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'stock_actual' => 1,
        'stock_minimo' => 5,
        'activo' => true,
    ]);

    /** @var ProfitReportService $profitService */
    $profitService = app(ProfitReportService::class);
    $kpis = $profitService->getDashboardKpis($tenant->id, true);

    expect($kpis['ventas_hoy_monto'])->toBe(500000.0)
        ->and($kpis['ventas_hoy_cantidad'])->toBe(1)
        ->and($kpis['vehiculos_en_taller'])->toBe(1)
        ->and($kpis['cuentas_por_cobrar_total'])->toBe(300000.0)
        ->and($kpis['productos_bajo_stock_count'])->toBe(1);

    // Refresh cache route
    $this->actingAs($user)
        ->post(route('dashboard.refresh-cache'))
        ->assertRedirect()
        ->assertSessionHas('success');
});

test('reports and dashboard enforce strict multi-tenant isolation', function () {
    $tenantA = Tenant::factory()->create();
    $userA = User::factory()->create(['tenant_id' => $tenantA->id]);

    $tenantB = Tenant::factory()->create();
    $userB = User::factory()->create(['tenant_id' => $tenantB->id]);

    // Tenant A: 1 orden por 900.000 Gs
    $cliA = Cliente::factory()->create(['tenant_id' => $tenantA->id]);
    Orden::create([
        'tenant_id' => $tenantA->id,
        'numero_orden' => 'OP-A-01',
        'cliente_id' => $cliA->id,
        'origen' => OrigenOrden::Mostrador,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'total_general' => 900000,
        'costo_total_historico' => 300000,
        'total_neto_sin_iva' => 818181.82,
        'created_by' => $userA->id,
    ]);

    // Tenant B: 1 orden por 150.000 Gs
    $cliB = Cliente::factory()->create(['tenant_id' => $tenantB->id]);
    Orden::create([
        'tenant_id' => $tenantB->id,
        'numero_orden' => 'OP-B-01',
        'cliente_id' => $cliB->id,
        'origen' => OrigenOrden::Mostrador,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'total_general' => 150000,
        'costo_total_historico' => 50000,
        'total_neto_sin_iva' => 136363.64,
        'created_by' => $userB->id,
    ]);

    /** @var ProfitReportService $profitService */
    $profitService = app(ProfitReportService::class);

    $reportA = $profitService->generateProfitReport($tenantA->id, ['con_iva' => true]);
    $reportB = $profitService->generateProfitReport($tenantB->id, ['con_iva' => true]);

    expect($reportA['resumen']['ingresos_totales'])->toBe(900000.0)
        ->and($reportB['resumen']['ingresos_totales'])->toBe(150000.0);
});

test('authenticated user can view report pages with inertia props and filters', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('reportes.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Reportes/Index')
            ->has('reporte')
            ->has('taller')
            ->has('activeTab')
            ->has('filtros')
        );

    $this->actingAs($user)
        ->get(route('reportes.taller'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Reportes/Index')
            ->where('activeTab', 'taller')
        );

    $this->actingAs($user)
        ->get(route('reportes.iva'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Reportes/Index')
            ->where('activeTab', 'iva')
        );

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Dashboard')
            ->has('kpis')
            ->has('stats')
        );
});
