<?php

use App\Actions\Taller\AddOrdenItemAction;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\MetodoPago;
use App\Enums\OrigenOrden;
use App\Enums\TasaIva;
use App\Models\Caja;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\CobroMetodo;
use App\Models\Marca;
use App\Models\Orden;
use App\Models\Producto;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ProfitReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('executive summary computes top products by units and revenue while excluding cancelled and other tenant orders', function () {
    $tenant = Tenant::factory()->create();
    $otherTenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $otherUser = User::factory()->create(['tenant_id' => $otherTenant->id]);

    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $otherCliente = Cliente::factory()->create(['tenant_id' => $otherTenant->id]);
    $marca = Marca::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Pirelli']);

    $prodBarato = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'marca_id' => $marca->id,
        'nombre' => 'Válvula Metálica',
        'medida_cubierta' => null,
        'costo_unitario_actual' => 10000,
        'precio_venta_sugerido' => 22000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $prodCaro = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'marca_id' => $marca->id,
        'nombre' => 'Cubierta Scorpion 265/65 R17',
        'medida_cubierta' => '265/65 R17',
        'costo_unitario_actual' => 600000,
        'precio_venta_sugerido' => 1100000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $prodOtroTenant = Producto::factory()->create([
        'tenant_id' => $otherTenant->id,
        'nombre' => 'Producto Ajeno',
    ]);

    $addItem = app(AddOrdenItemAction::class);

    // Orden completada: 5 válvulas (110.000) + 1 cubierta cara (1.100.000)
    $ordenOk = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => null,
        'origen' => OrigenOrden::Mostrador,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'created_by' => $user->id,
    ]);

    $addItem->execute($tenant->id, $ordenOk, [
        'tipo_item' => 'producto',
        'producto_id' => $prodBarato->id,
        'cantidad' => 5,
        'precio_unitario_con_iva' => 22000,
    ]);
    $addItem->execute($tenant->id, $ordenOk, [
        'tipo_item' => 'producto',
        'producto_id' => $prodCaro->id,
        'cantidad' => 1,
        'precio_unitario_con_iva' => 1100000,
    ]);

    // Orden anulada (no debe sumar)
    $ordenAnulada = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => null,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Anulada,
        'created_by' => $user->id,
    ]);
    $addItem->execute($tenant->id, $ordenAnulada, [
        'tipo_item' => 'producto',
        'producto_id' => $prodCaro->id,
        'cantidad' => 10,
        'precio_unitario_con_iva' => 1100000,
    ]);

    // Orden de otro tenant (no debe mezclarse)
    $ordenOther = Orden::factory()->create([
        'tenant_id' => $otherTenant->id,
        'cliente_id' => $otherCliente->id,
        'vehiculo_id' => null,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'created_by' => $otherUser->id,
    ]);
    $addItem->execute($otherTenant->id, $ordenOther, [
        'tipo_item' => 'producto',
        'producto_id' => $prodOtroTenant->id,
        'cantidad' => 20,
        'precio_unitario_con_iva' => 50000,
    ]);

    $service = app(ProfitReportService::class);
    $filters = [
        'fecha_desde' => now()->startOfMonth()->toDateString(),
        'fecha_hasta' => now()->toDateString(),
        'con_iva' => true,
    ];
    $reporte = $service->generateProfitReport($tenant->id, $filters);
    $taller = $service->getWorkshopAnalytics($tenant->id, $filters);
    $resumen = $service->getExecutiveSummary($tenant->id, $filters, $reporte, $taller);

    expect($resumen['top_productos']['por_unidades'])->toHaveCount(2);
    expect($resumen['top_productos']['por_unidades'][0]['producto_id'])->toBe($prodBarato->id);
    expect($resumen['top_productos']['por_unidades'][0]['total_unidades'])->toBe(5.0);
    expect($resumen['top_productos']['por_unidades'][0]['marca'])->toBe('Pirelli');

    expect($resumen['top_productos']['por_ingresos'][0]['producto_id'])->toBe($prodCaro->id);
    expect($resumen['top_productos']['por_ingresos'][0]['total_ingresos'])->toBe(1100000.0);
    expect($resumen['kpis_rapidos']['ticket_promedio'])->toBe(1210000.0);
});

test('executive summary computes payment methods breakdown and previous period comparison', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Caja Principal',
        'punto_expedicion_defecto' => '001',
        'activa' => true,
    ]);
    $sesion = SesionCaja::create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $user->id,
        'fecha_apertura' => now(),
        'monto_apertura_efectivo' => 0,
        'estado' => 'abierta',
    ]);

    // Venta período actual: 1.000.000 Gs (600k efectivo, 400k transferencia)
    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => null,
        'fecha_emision' => '2026-12-10 10:00:00',
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'total_general' => 1000000,
        'total_neto_sin_iva' => 909090.91,
        'costo_total_historico' => 400000,
        'created_by' => $user->id,
    ]);

    // Orden a cuenta corriente en período actual: 250.000 Gs pendiente
    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => null,
        'fecha_emision' => '2026-12-11 10:00:00',
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::AcumuladoCuenta,
        'total_general' => 250000,
        'total_neto_sin_iva' => 227272.73,
        'costo_total_historico' => 100000,
        'saldo_pendiente' => 250000,
        'created_by' => $user->id,
    ]);

    // Venta período anterior equivalente (Noviembre 2026): 500.000 Gs
    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => null,
        'fecha_emision' => '2026-11-10 10:00:00',
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'total_general' => 500000,
        'total_neto_sin_iva' => 454545.45,
        'costo_total_historico' => 200000,
        'created_by' => $user->id,
    ]);

    $cobroOk = Cobro::create([
        'tenant_id' => $tenant->id,
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'numero_recibo' => 'REC-202612-0001',
        'fecha_cobro' => '2026-12-10 10:05:00',
        'monto_total_cobrado' => 1000000,
        'estado' => 'confirmado',
        'created_by' => $user->id,
    ]);

    CobroMetodo::create([
        'cobro_id' => $cobroOk->id,
        'metodo_pago' => MetodoPago::Efectivo,
        'monto' => 600000,
    ]);
    CobroMetodo::create([
        'cobro_id' => $cobroOk->id,
        'metodo_pago' => MetodoPago::Transferencia,
        'monto' => 400000,
    ]);

    // Cobro anulado (no debe contar en formas de pago)
    $cobroAnulado = Cobro::create([
        'tenant_id' => $tenant->id,
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'numero_recibo' => 'REC-202612-0002',
        'fecha_cobro' => '2026-12-10 11:05:00',
        'monto_total_cobrado' => 999000,
        'estado' => 'anulado',
        'created_by' => $user->id,
    ]);
    CobroMetodo::create([
        'cobro_id' => $cobroAnulado->id,
        'metodo_pago' => MetodoPago::Qr,
        'monto' => 999000,
    ]);

    $service = app(ProfitReportService::class);
    $filters = [
        'fecha_desde' => '2026-12-01',
        'fecha_hasta' => '2026-12-31',
        'con_iva' => true,
    ];
    $reporte = $service->generateProfitReport($tenant->id, $filters);
    $taller = $service->getWorkshopAnalytics($tenant->id, $filters);
    $resumen = $service->getExecutiveSummary($tenant->id, $filters, $reporte, $taller);

    expect($resumen['formas_pago']['total_cobrado'])->toBe(1000000.0);
    expect($resumen['formas_pago']['cantidad_cobros'])->toBe(1);
    expect($resumen['formas_pago']['items'])->toHaveCount(2);
    expect($resumen['formas_pago']['items'][0]['metodo'])->toBe('efectivo');
    expect($resumen['formas_pago']['items'][0]['porcentaje'])->toBe(60.0);
    expect($resumen['formas_pago']['items'][1]['metodo'])->toBe('transferencia');
    expect($resumen['formas_pago']['items'][1]['porcentaje'])->toBe(40.0);
    expect($resumen['formas_pago']['cuenta_corriente_pendiente'])->toBe(250000.0);
    expect($resumen['formas_pago']['cuenta_corriente_ordenes'])->toBe(1);

    // Ingresos actuales = 1.250.000 vs Noviembre = 500.000 -> +150.0%
    expect($resumen['comparativa']['ingresos_anterior'])->toBe(500000.0);
    expect($resumen['comparativa']['variacion_ingresos_pct'])->toBe(150.0);
});

test('reportes index defaults to resumida view and dedicated sub-routes preserve completa view', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('reportes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Reportes/Index')
            ->where('vista', 'resumida')
            ->has('resumenEjecutivo.top_productos.por_unidades')
            ->has('resumenEjecutivo.top_servicios.por_cantidad')
            ->has('resumenEjecutivo.formas_pago.items')
            ->has('resumenEjecutivo.comparativa')
            ->has('resumenEjecutivo.evolucion_grafica')
        );

    $this->actingAs($user)
        ->get(route('reportes.index', ['vista' => 'completa', 'fecha_desde' => '2026-01-01', 'fecha_hasta' => '2026-12-31']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Reportes/Index')
            ->where('vista', 'completa')
            ->where('resumenEjecutivo.evolucion_grafica.granularidad', 'mes')
        );

    $this->actingAs($user)
        ->get(route('reportes.taller'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Reportes/Index')
            ->where('vista', 'completa')
            ->where('activeTab', 'taller')
        );
});
