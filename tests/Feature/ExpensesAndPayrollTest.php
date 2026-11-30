<?php

use App\Actions\Liquidaciones\CalculateEmployeeCommissionAction;
use App\Enums\CargoEmpleado;
use App\Enums\EstadoGastoOperativo;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Enums\ModalidadPagoEmpleado;
use App\Enums\TasaIva;
use App\Enums\TipoItem;
use App\Enums\TipoLiquidacionSalario;
use App\Models\Caja;
use App\Models\CatalogoServicio;
use App\Models\CategoriaGasto;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\GastoOperativo;
use App\Models\LiquidacionSalario;
use App\Models\MovimientoCaja;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\Proveedor;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing expenses and payroll routes', function () {
    $this->get(route('gastos.index'))->assertRedirect(route('login'));
    $this->post(route('gastos.store'), [])->assertRedirect(route('login'));
    $this->get(route('liquidaciones.index'))->assertRedirect(route('login'));
    $this->post(route('liquidaciones.store'), [])->assertRedirect(route('login'));
});

test('user can view operative expenses dashboard with tenant isolation', function () {
    $tenantA = Tenant::factory()->create();
    $userA = User::factory()->create(['tenant_id' => $tenantA->id]);
    $catA = CategoriaGasto::factory()->create(['tenant_id' => $tenantA->id, 'nombre' => 'Alquiler Taller']);
    GastoOperativo::factory()->create([
        'tenant_id' => $tenantA->id,
        'categoria_gasto_id' => $catA->id,
        'fecha_gasto' => now()->format('Y-m-d'),
        'descripcion' => 'Alquiler Octubre',
        'monto_total' => 3500000,
    ]);

    $tenantB = Tenant::factory()->create();
    $userB = User::factory()->create(['tenant_id' => $tenantB->id]);
    $catB = CategoriaGasto::factory()->create(['tenant_id' => $tenantB->id, 'nombre' => 'Servicios ANDE']);
    GastoOperativo::factory()->create([
        'tenant_id' => $tenantB->id,
        'categoria_gasto_id' => $catB->id,
        'fecha_gasto' => now()->format('Y-m-d'),
        'descripcion' => 'Luz ANDE Noviembre',
        'monto_total' => 1200000,
    ]);

    $response = $this->actingAs($userA)->get(route('gastos.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Gastos/Index')
            ->has('gastos.data', 1)
            ->where('gastos.data.0.descripcion', 'Alquiler Octubre')
            ->has('categorias', 1)
            ->where('categorias.0.nombre', 'Alquiler Taller')
        );
});

test('user can create operative expense with exact Paraguayan VAT breakdown', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $categoria = CategoriaGasto::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Insumos de Gomería']);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id]);

    // Gasto con IVA 10%: Total 1.100.000 -> IVA 10% = 100.000, Neto = 1.000.000
    $response = $this->actingAs($user)->post(route('gastos.store'), [
        'categoria_gasto_id' => $categoria->id,
        'proveedor_id' => $proveedor->id,
        'fecha_gasto' => '2026-11-03',
        'nro_comprobante' => '001-001-0001234',
        'descripcion' => 'Compra de parches vulcanizados y pegamento',
        'tasa_iva' => 10,
        'monto_total' => 1100000,
        'metodo_pago' => MetodoPago::Transferencia->value,
    ]);

    $response->assertRedirect()->assertSessionHas('success');

    $gasto = GastoOperativo::where('tenant_id', $tenant->id)->first();
    expect($gasto)->not->toBeNull()
        ->and((float) $gasto->monto_total)->toEqual(1100000.00)
        ->and((float) $gasto->monto_iva_credito)->toEqual(100000.00)
        ->and((float) $gasto->monto_neto_sin_iva)->toEqual(1000000.00)
        ->and($gasto->tasa_iva)->toEqual(TasaIva::Iva10)
        ->and($gasto->estado)->toEqual(EstadoGastoOperativo::Registrado)
        ->and($gasto->sesion_caja_id)->toBeNull();
});

test('user can create operative expense with IVA 5% and 0% (exenta)', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $categoria = CategoriaGasto::factory()->create(['tenant_id' => $tenant->id]);

    // Gasto con IVA 5%: Total 210.000 -> IVA 5% = 10.000, Neto = 200.000
    $this->actingAs($user)->post(route('gastos.store'), [
        'categoria_gasto_id' => $categoria->id,
        'fecha_gasto' => '2026-11-03',
        'descripcion' => 'Insumo de tasa reducida 5%',
        'tasa_iva' => 5,
        'monto_total' => 210000,
        'metodo_pago' => MetodoPago::Efectivo->value,
    ])->assertRedirect()->assertSessionHas('success');

    $gasto5 = GastoOperativo::where('descripcion', 'Insumo de tasa reducida 5%')->first();
    expect((float) $gasto5->monto_iva_credito)->toEqual(10000.00)
        ->and((float) $gasto5->monto_neto_sin_iva)->toEqual(200000.00);

    // Gasto Exento (IVA 0%): Total 500.000 -> IVA = 0, Neto = 500.000
    $this->actingAs($user)->post(route('gastos.store'), [
        'categoria_gasto_id' => $categoria->id,
        'fecha_gasto' => '2026-11-03',
        'descripcion' => 'Impuesto municipal exento',
        'tasa_iva' => 0,
        'monto_total' => 500000,
        'metodo_pago' => MetodoPago::Transferencia->value,
    ])->assertRedirect()->assertSessionHas('success');

    $gasto0 = GastoOperativo::where('descripcion', 'Impuesto municipal exento')->first();
    expect((float) $gasto0->monto_iva_credito)->toEqual(0.00)
        ->and((float) $gasto0->monto_neto_sin_iva)->toEqual(500000.00);
});

test('validation milestone: recording operative expense from petty cash deducts expected cashier balance and creates cash movement', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Caja Mostrador']);

    // Abrir sesión de caja con fondo inicial de 1.000.000 Gs.
    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $user->id,
        'monto_apertura_efectivo' => 1000000,
        'total_ingresos_efectivo' => 0,
        'total_egresos_efectivo' => 0,
        'saldo_esperado_efectivo' => 1000000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $categoria = CategoriaGasto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Artículos de Limpieza',
        'es_fijo' => false,
    ]);

    // Registrar gasto de 150.000 Gs pagado con efectivo desde caja chica
    $response = $this->actingAs($user)->post(route('gastos.store'), [
        'categoria_gasto_id' => $categoria->id,
        'sesion_caja_id' => $sesion->id,
        'fecha_gasto' => '2026-11-03',
        'nro_comprobante' => 'REC-0099',
        'descripcion' => 'Compra de detergente industrial y trapos de taller',
        'tasa_iva' => 10,
        'monto_total' => 150000,
        'metodo_pago' => MetodoPago::Efectivo->value,
        'pagar_con_caja_chica' => true,
    ]);

    $response->assertRedirect()->assertSessionHas('success');

    // 1. Verificar el gasto operativo
    $gasto = GastoOperativo::where('tenant_id', $tenant->id)->first();
    expect($gasto)->not->toBeNull()
        ->and($gasto->sesion_caja_id)->toEqual($sesion->id)
        ->and((float) $gasto->monto_total)->toEqual(150000.00);

    // 2. Hito crítico: Verificar el descuento en el saldo esperado del cajero
    $sesion->refresh();
    expect((float) $sesion->total_egresos_efectivo)->toEqual(150000.00)
        ->and((float) $sesion->saldo_esperado_efectivo)->toEqual(850000.00); // 1.000.000 - 150.000

    // 3. Verificar libro mayor (movimientos_caja)
    $movimiento = MovimientoCaja::where('tenant_id', $tenant->id)
        ->where('sesion_caja_id', $sesion->id)
        ->where('origen_type', 'gasto_operativo')
        ->where('origen_id', $gasto->id)
        ->first();

    expect($movimiento)->not->toBeNull()
        ->and($movimiento->tipo)->toEqual('egreso')
        ->and($movimiento->categoria_movimiento)->toEqual('gasto_menor')
        ->and((float) $movimiento->monto)->toEqual(150000.00)
        ->and($movimiento->concepto)->toContain('Gasto [Artículos de Limpieza]');
});

test('cannot record petty cash expense that exceeds available cash in session', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $user->id,
        'monto_apertura_efectivo' => 200000,
        'total_ingresos_efectivo' => 0,
        'total_egresos_efectivo' => 0,
        'saldo_esperado_efectivo' => 200000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $categoria = CategoriaGasto::factory()->create(['tenant_id' => $tenant->id]);

    // Intenta gastar 500.000 cuando la caja solo tiene 200.000
    $response = $this->actingAs($user)->post(route('gastos.store'), [
        'categoria_gasto_id' => $categoria->id,
        'sesion_caja_id' => $sesion->id,
        'fecha_gasto' => '2026-11-03',
        'descripcion' => 'Gasto excesivo',
        'tasa_iva' => 10,
        'monto_total' => 500000,
        'metodo_pago' => MetodoPago::Efectivo->value,
        'pagar_con_caja_chica' => true,
    ]);

    $response->assertRedirect()->assertSessionHas('error');
    $sesion->refresh();
    expect((float) $sesion->saldo_esperado_efectivo)->toEqual(200000.00);
    expect(GastoOperativo::count())->toEqual(0);
});

test('canceling an operative expense restores cash session balance and records compensatory movement', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $user->id,
        'monto_apertura_efectivo' => 1000000,
        'total_ingresos_efectivo' => 0,
        'total_egresos_efectivo' => 0,
        'saldo_esperado_efectivo' => 1000000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $categoria = CategoriaGasto::factory()->create(['tenant_id' => $tenant->id]);

    // Registrar gasto de 200.000
    $this->actingAs($user)->post(route('gastos.store'), [
        'categoria_gasto_id' => $categoria->id,
        'sesion_caja_id' => $sesion->id,
        'fecha_gasto' => '2026-11-03',
        'descripcion' => 'Gasto a anular',
        'tasa_iva' => 10,
        'monto_total' => 200000,
        'metodo_pago' => MetodoPago::Efectivo->value,
        'pagar_con_caja_chica' => true,
    ]);

    $gasto = GastoOperativo::where('descripcion', 'Gasto a anular')->first();
    $sesion->refresh();
    expect((float) $sesion->saldo_esperado_efectivo)->toEqual(800000.00);

    // Anular el gasto
    $response = $this->actingAs($user)->post(route('gastos.anular', $gasto));
    $response->assertRedirect()->assertSessionHas('success');

    $gasto->refresh();
    expect($gasto->estado)->toEqual(EstadoGastoOperativo::Anulado);

    // Saldo restaurado
    $sesion->refresh();
    expect((float) $sesion->total_egresos_efectivo)->toEqual(0.00)
        ->and((float) $sesion->saldo_esperado_efectivo)->toEqual(1000000.00);

    // Movimiento de reverso
    $reverso = MovimientoCaja::where('tenant_id', $tenant->id)
        ->where('categoria_movimiento', 'reverso_anulacion')
        ->first();
    expect($reverso)->not->toBeNull()
        ->and($reverso->tipo)->toEqual('ingreso')
        ->and((float) $reverso->monto)->toEqual(200000.00);
});

test('crud operations for expense categories with unique validation per tenant', function () {
    $tenantA = Tenant::factory()->create();
    $userA = User::factory()->create(['tenant_id' => $tenantA->id]);

    // Crear categoría en Tenant A
    $response = $this->actingAs($userA)->post(route('categorias-gasto.store'), [
        'nombre' => 'Alquiler',
        'es_fijo' => true,
    ]);
    $response->assertRedirect()->assertSessionHas('success');

    expect(CategoriaGasto::where('tenant_id', $tenantA->id)->where('nombre', 'Alquiler')->exists())->toBeTrue();

    // Intentar duplicar nombre en Tenant A falla validación
    $duplicate = $this->actingAs($userA)->post(route('categorias-gasto.store'), [
        'nombre' => 'Alquiler',
        'es_fijo' => true,
    ]);
    $duplicate->assertSessionHasErrors('nombre');

    // Tenant B puede usar el mismo nombre sin colisión
    $tenantB = Tenant::factory()->create();
    $userB = User::factory()->create(['tenant_id' => $tenantB->id]);
    $responseB = $this->actingAs($userB)->post(route('categorias-gasto.store'), [
        'nombre' => 'Alquiler',
        'es_fijo' => true,
    ]);
    $responseB->assertRedirect()->assertSessionHas('success');
    expect(CategoriaGasto::where('tenant_id', $tenantB->id)->where('nombre', 'Alquiler')->exists())->toBeTrue();

    // No se puede eliminar una categoría si tiene gastos asociados
    $catA = CategoriaGasto::withoutGlobalScope('tenant')
        ->where('tenant_id', $tenantA->id)
        ->where('nombre', 'Alquiler')
        ->first();
    GastoOperativo::factory()->create([
        'tenant_id' => $tenantA->id,
        'categoria_gasto_id' => $catA->id,
    ]);

    $deleteResponse = $this->actingAs($userA)->delete(route('categorias-gasto.destroy', $catA));
    $deleteResponse->assertRedirect()->assertSessionHas('error');
    expect(CategoriaGasto::whereKey($catA->id)->exists())->toBeTrue();
});

test('user can record monthly salary liquidation and petty cash advance to employee', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $user->id,
        'monto_apertura_efectivo' => 2000000,
        'saldo_esperado_efectivo' => 2000000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $empleado = Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_completo' => 'Juan Carlos Gomero',
        'cargo' => CargoEmpleado::Gomero,
        'modalidad_pago' => ModalidadPagoEmpleado::Mensual,
        'salario_base' => 3500000,
        'porcentaje_comision' => 10,
        'activo' => true,
    ]);

    // 1. Adelanto quincenal de 500.000 Gs pagado desde caja chica
    $resAdelanto = $this->actingAs($user)->post(route('liquidaciones.store'), [
        'empleado_id' => $empleado->id,
        'periodo_anio' => 2026,
        'periodo_mes' => 11,
        'tipo' => TipoLiquidacionSalario::Adelanto->value,
        'fecha_pago' => '2026-11-15',
        'monto' => 500000,
        'metodo_pago' => MetodoPago::Efectivo->value,
        'sesion_caja_id' => $sesion->id,
        'pagar_con_caja_chica' => true,
        'observaciones' => 'Anticipo quincena',
    ]);

    $resAdelanto->assertRedirect()->assertSessionHas('success');

    $sesion->refresh();
    expect((float) $sesion->saldo_esperado_efectivo)->toEqual(1500000.00); // 2.000.000 - 500.000

    $movimientoSalario = MovimientoCaja::where('tenant_id', $tenant->id)
        ->where('origen_type', 'liquidacion_salario')
        ->first();
    expect($movimientoSalario)->not->toBeNull()
        ->and($movimientoSalario->categoria_movimiento)->toEqual('pago_salario')
        ->and((float) $movimientoSalario->monto)->toEqual(500000.00);

    // 2. Liquidación de sueldo mensual vía transferencia
    $resSueldo = $this->actingAs($user)->post(route('liquidaciones.store'), [
        'empleado_id' => $empleado->id,
        'periodo_anio' => 2026,
        'periodo_mes' => 11,
        'tipo' => TipoLiquidacionSalario::SueldoMensual->value,
        'fecha_pago' => '2026-11-30',
        'monto' => 3000000, // Salario restante tras adelanto
        'metodo_pago' => MetodoPago::Transferencia->value,
        'observaciones' => 'Saldo de salario mensual Noviembre 2026',
    ]);

    $resSueldo->assertRedirect()->assertSessionHas('success');

    expect(LiquidacionSalario::where('empleado_id', $empleado->id)->count())->toEqual(2);
});

test('calculate and liquidate commission for alignment and tire technicians based on completed work order services', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    // Empleado Alineador con 15% de comisión sobre mano de obra
    $alineador = Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_completo' => 'Marcos Alineador',
        'cargo' => CargoEmpleado::Alineador,
        'porcentaje_comision' => 15, // 15%
        'activo' => true,
    ]);

    $servicioAlineacion = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Alineación Computarizada 3D',
        'precio_base' => 150000,
        'tasa_iva' => 10,
    ]);

    $servicioBalanceo = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Balanceo Dinámico 4 Ruedas',
        'precio_base' => 100000,
        'tasa_iva' => 10,
    ]);

    // Orden 1: 1 Alineación realizada por Marcos (150.000 bruto -> neto sin IVA = 136.363,64)
    $orden1 = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'fecha_emision' => '2026-11-05',
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'total_general' => 150000,
        'total_neto_sin_iva' => 136363.64,
    ]);

    OrdenItem::factory()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden1->id,
        'tipo_item' => TipoItem::Servicio,
        'producto_id' => null,
        'catalogo_servicio_id' => $servicioAlineacion->id,
        'tecnico_ejecutor_id' => $alineador->id,
        'descripcion_historica' => 'Alineación Computarizada 3D',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 150000,
        'subtotal_bruto' => 150000,
        'subtotal_neto_sin_iva' => 136363.64,
        'tasa_iva' => 10,
    ]);

    // Orden 2: 1 Balanceo realizado por Marcos (100.000 bruto -> neto sin IVA = 90.909,09)
    $orden2 = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'fecha_emision' => '2026-11-10',
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'total_general' => 100000,
        'total_neto_sin_iva' => 90909.09,
    ]);

    OrdenItem::factory()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden2->id,
        'tipo_item' => TipoItem::Servicio,
        'producto_id' => null,
        'catalogo_servicio_id' => $servicioBalanceo->id,
        'tecnico_ejecutor_id' => $alineador->id,
        'descripcion_historica' => 'Balanceo Dinámico 4 Ruedas',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 100000,
        'subtotal_bruto' => 100000,
        'subtotal_neto_sin_iva' => 90909.09,
        'tasa_iva' => 10,
    ]);

    // 1. Ejecutar acción de cálculo de comisiones
    /** @var CalculateEmployeeCommissionAction $calculator */
    $calculator = app(CalculateEmployeeCommissionAction::class);
    $result = $calculator->execute($tenant->id, $alineador->id, 2026, 11);

    expect($result['cantidad_servicios'])->toEqual(2)
        ->and($result['total_servicios_bruto'])->toEqual(250000.00)
        ->and($result['total_servicios_neto'])->toEqual(227272.73)
        // 227.272,73 * 15% = 34.090,91
        ->and($result['comision_generada'])->toEqual(34090.91)
        ->and($result['comision_pagada'])->toEqual(0.00)
        ->and($result['comision_pendiente'])->toEqual(34090.91);

    // 2. Probar el endpoint JSON de cálculo de comisiones
    $apiResponse = $this->actingAs($user)->getJson(route('liquidaciones.comisiones.calcular', [
        'empleado_id' => $alineador->id,
        'periodo_anio' => 2026,
        'periodo_mes' => 11,
    ]));

    $apiResponse->assertOk()
        ->assertJsonPath('cantidad_servicios', 2)
        ->assertJsonPath('comision_generada', 34090.91)
        ->assertJsonPath('comision_pendiente', 34090.91);

    // 3. Liquidar la comisión del alineador
    $this->actingAs($user)->post(route('liquidaciones.store'), [
        'empleado_id' => $alineador->id,
        'periodo_anio' => 2026,
        'periodo_mes' => 11,
        'tipo' => TipoLiquidacionSalario::Comision->value,
        'fecha_pago' => '2026-11-30',
        'monto' => 34090.91,
        'metodo_pago' => MetodoPago::Transferencia->value,
        'observaciones' => 'Liquidación de comisiones Noviembre 2026',
    ])->assertRedirect()->assertSessionHas('success');

    // 4. Volver a consultar comisiones y verificar que el saldo pendiente ahora es 0
    $recheck = $calculator->execute($tenant->id, $alineador->id, 2026, 11);
    expect($recheck['comision_pagada'])->toEqual(34090.91)
        ->and($recheck['comision_pendiente'])->toEqual(0.00);
});
