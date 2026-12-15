<?php

use App\Actions\Caja\OpenCashSessionAction;
use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Enums\TasaIva;
use App\Models\Caja;
use App\Models\CatalogoServicio;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\CobroImputacion;
use App\Models\Factura;
use App\Models\MovimientoCaja;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing cash register routes', function () {
    $this->get(route('caja.index'))->assertRedirect(route('login'));
    $this->post(route('caja.open'), [])->assertRedirect(route('login'));
});

test('user can view cash register dashboard with tenant isolation', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Caja Central']);

    $response = $this->actingAs($user)->get(route('caja.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Caja/Index')
            ->has('cajasDisponibles', 1)
            ->where('cajasDisponibles.0.nombre', 'Caja Central')
            ->where('sesionActiva', null)
            ->has('ordenesPendientes')
            ->has('cobrosRecientes')
            ->has('movimientosRecientes')
        );
});

test('cashier can open a cash session with initial amount and record opening movement', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);

    $payload = [
        'caja_id' => $caja->id,
        'monto_apertura_efectivo' => 250000,
        'observaciones' => 'Apertura de turno mañana',
    ];

    $response = $this->actingAs($user)->post(route('caja.open'), $payload);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('caja.index'));

    $sesion = SesionCaja::where('tenant_id', $tenant->id)->first();
    expect($sesion)->not->toBeNull();
    expect($sesion->caja_id)->toBe($caja->id);
    expect($sesion->cajero_user_id)->toBe($user->id);
    expect((float) $sesion->monto_apertura_efectivo)->toBe(250000.0);
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(250000.0);
    expect($sesion->estado)->toBe(EstadoSesionCaja::Abierta);

    // Initial cash movement registered
    $mov = MovimientoCaja::where('sesion_caja_id', $sesion->id)->first();
    expect($mov)->not->toBeNull();
    expect($mov->tipo)->toBe('ingreso');
    expect($mov->categoria_movimiento)->toBe('aporte_apertura');
    expect((float) $mov->monto)->toBe(250000.0);
});

test('cashier cannot open two sessions simultaneously due to unique constraint and domain validation', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja1 = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $caja2 = Caja::factory()->create(['tenant_id' => $tenant->id]);

    // First session open
    SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja1->id,
        'cajero_user_id' => $user->id,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    // Second session attempt by same user
    $this->expectException(DomainException::class);

    $action = app(OpenCashSessionAction::class);
    $action->execute($tenant->id, $user->id, [
        'caja_id' => $caja2->id,
        'monto_apertura_efectivo' => 100000,
    ]);
});

test('cashier can pay a workshop order with mixed payments updating balances and receipt', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'saldo_pendiente_cache' => 500000,
    ]);
    $vehiculo = Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
    ]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $user->id,
        'monto_apertura_efectivo' => 200000,
        'saldo_esperado_efectivo' => 200000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    // Create an order finished in workshop with 500.000 Gs pending
    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 500000,
        'saldo_pendiente' => 500000,
        'monto_pagado' => 0,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_pago' => EstadoPagoOrden::Pendiente,
    ]);

    $payload = [
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'orden_ids' => [$orden->id],
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 200000,
            ],
            [
                'metodo_pago' => 'transferencia',
                'monto' => 300000,
                'referencia_comprobante' => 'TRANSF-BANC-88992',
            ],
        ],
        'observaciones' => 'Pago mixto con comprobante verificado',
    ];

    $response = $this->actingAs($user)->post(route('caja.payments.store'), $payload);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('caja.index'));
    $response->assertSessionHas('postCobro');
    $postCobro = session('postCobro');
    expect((float) $postCobro['monto_total'])->toEqual(500000.0);
    expect($postCobro['orden_ids'])->toContain($orden->id);
    $cobro = Cobro::where('tenant_id', $tenant->id)->with(['metodos', 'imputaciones'])->first();
    expect($cobro)->not->toBeNull();
    expect((float) $cobro->monto_total_cobrado)->toBe(500000.0);
    expect($cobro->numero_recibo)->toStartWith('REC-');
    expect($cobro->metodos)->toHaveCount(2);
    expect($cobro->imputaciones)->toHaveCount(1);
    expect((float) $cobro->imputaciones[0]->monto_imputado)->toBe(500000.0);

    // Order updated to completed & paid
    $orden->refresh();
    expect((float) $orden->monto_pagado)->toBe(500000.0);
    expect((float) $orden->saldo_pendiente)->toBe(0.0);
    expect($orden->estado_pago->value)->toBe(EstadoPagoOrden::Pagado->value);
    expect($orden->estado_operativo->value)->toBe(EstadoOperativoOrden::Completada->value);

    // Client cache updated
    $cliente->refresh();
    expect((float) $cliente->saldo_pendiente_cache)->toBe(0.0);

    // Cash session balances updated
    $sesion->refresh();
    expect((float) $sesion->total_ingresos_efectivo)->toBe(200000.0);
    expect((float) $sesion->total_ingresos_otros)->toBe(300000.0);
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(400000.0); // 200k initial + 200k cash collected

    // Movement in cash ledger
    $movCobro = MovimientoCaja::where('sesion_caja_id', $sesion->id)
        ->where('categoria_movimiento', 'cobro_orden')
        ->first();
    expect($movCobro)->not->toBeNull();
    expect((float) $movCobro->monto)->toBe(500000.0);
    expect($movCobro->metodo_pago->value)->toBe(MetodoPago::Mixto->value);
});

test('cashier can register and charge a quick walk-in service in one step', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $user->id,
        'monto_apertura_efectivo' => 100000,
        'saldo_esperado_efectivo' => 100000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $servicio = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Parche de Neumático al Paso',
        'precio_base' => 35000,
        'tasa_iva' => 10,
    ]);

    $payload = [
        'cliente_id' => $cliente->id,
        'observaciones' => 'Parche rápido rueda delantera izquierda',
        'items' => [
            [
                'tipo_item' => 'servicio',
                'catalogo_servicio_id' => $servicio->id,
                'cantidad' => 1,
                'precio_unitario_con_iva' => 35000,
            ],
        ],
        'sesion_caja_id' => $sesion->id,
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 35000,
            ],
        ],
    ];

    $response = $this->actingAs($user)->post(route('caja.quick-service'), $payload);

    $response->assertSessionHasNoErrors();
    $postCobro = session('postCobro');
    $orden = Orden::where('tenant_id', $tenant->id)->where('origen', 'taller')->first();
    expect($postCobro)->not->toBeNull();
    expect($postCobro)->toHaveKeys(['cobro_id', 'numero_recibo', 'monto_total', 'cliente_id', 'cliente_nombre', 'cliente_ruc', 'orden_ids', 'numero_orden', 'ya_facturado']);
    expect((float) $postCobro['monto_total'])->toEqual(35000.0);
    expect($postCobro['orden_ids'])->toEqual([$orden->id]);
    expect($postCobro['numero_orden'])->toBe($orden->numero_orden);
    expect($postCobro['ya_facturado'])->toBeFalse();
    expect($orden)->not->toBeNull();
    expect($orden->numero_orden)->toStartWith('OT-');
    expect($orden->ordenTrabajo)->not->toBeNull();
    expect($orden->ordenTrabajo->requiere_completar_ficha)->toBeTrue();
    expect((float) $orden->total_general)->toBe(35000.0);
    expect($orden->estado_pago->value)->toBe(EstadoPagoOrden::Pagado->value);
    expect($orden->estado_operativo->value)->toBe(EstadoOperativoOrden::Completada->value);

    // Sesion cash updated
    $sesion->refresh();
    expect((float) $sesion->total_ingresos_efectivo)->toBe(35000.0);
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(135000.0);
});

test('cashier can register manual cash withdrawal and drawer updates', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $user->id,
        'monto_apertura_efectivo' => 300000,
        'saldo_esperado_efectivo' => 300000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $payload = [
        'sesion_caja_id' => $sesion->id,
        'tipo' => 'egreso',
        'categoria_movimiento' => 'gasto_menor',
        'monto' => 45000,
        'concepto' => 'Compra de artículos de limpieza y hielo',
        'metodo_pago' => 'efectivo',
    ];

    $response = $this->actingAs($user)->post(route('caja.movements.store'), $payload);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('caja.index'));

    $sesion->refresh();
    expect((float) $sesion->total_egresos_efectivo)->toBe(45000.0);
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(255000.0);

    $mov = MovimientoCaja::where('sesion_caja_id', $sesion->id)->where('tipo', 'egreso')->first();
    expect($mov)->not->toBeNull();
    expect((float) $mov->monto)->toBe(45000.0);
    expect($mov->concepto)->toBe('Compra de artículos de limpieza y hielo');
});

test('customer with credit line can accumulate order in current account', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'permite_cuenta_corriente' => true,
        'limite_credito' => 5000000,
        'saldo_pendiente_cache' => 0,
    ]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'total_general' => 850000,
        'saldo_pendiente' => 850000,
        'monto_pagado' => 0,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_pago' => EstadoPagoOrden::Pendiente,
    ]);

    $response = $this->actingAs($user)->post(route('caja.orders.accumulate', $orden->id));

    $response->assertSessionHasNoErrors();

    $orden->refresh();
    expect($orden->estado_pago->value)->toBe(EstadoPagoOrden::AcumuladoCuenta->value);
    expect($orden->estado_operativo->value)->toBe(EstadoOperativoOrden::Completada->value);

    $cliente->refresh();
    expect((float) $cliente->saldo_pendiente_cache)->toBe(850000.0);
});

test('cashier can close session with reconciliation arqueo calculating differences', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $user->id,
        'monto_apertura_efectivo' => 200000,
        'total_ingresos_efectivo' => 300000,
        'total_egresos_efectivo' => 50000,
        'saldo_esperado_efectivo' => 450000, // 200k + 300k - 50k = 450.000
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $payload = [
        'saldo_declarado_cierre' => 460000, // Sobrante de 10.000 Gs
        'observaciones' => 'Sobrante de 10.000 Gs verificado en arqueo',
    ];

    $response = $this->actingAs($user)->post(route('caja.close', $sesion->id), $payload);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('caja.index'));

    $sesion->refresh();
    expect($sesion->estado)->toBe(EstadoSesionCaja::Cerrada);
    expect($sesion->fecha_cierre)->not->toBeNull();
    expect((float) $sesion->saldo_declarado_cierre)->toBe(460000.0);
    expect((float) $sesion->diferencia_arqueo)->toBe(10000.0);
    expect($sesion->observaciones)->toContain('Sobrante de 10.000 Gs');
});

test('milestone fase 5: full workflow: open cash session, process 50-50 mixed payment, verify balances and close session', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Caja Central Mostrador']);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    // 1. Abrir caja con 500.000 Gs en efectivo
    $openResponse = $this->actingAs($cajero)->post(route('caja.open'), [
        'caja_id' => $caja->id,
        'monto_apertura_efectivo' => 500000,
        'observaciones' => 'Apertura de turno',
    ]);
    $openResponse->assertSessionHasNoErrors();

    $sesion = SesionCaja::where('tenant_id', $tenant->id)->where('estado', EstadoSesionCaja::Abierta)->first();
    expect($sesion)->not->toBeNull();
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(500000.0);

    // 2. Orden de trabajo terminada por 1.000.000 Gs
    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 1000000,
        'saldo_pendiente' => 1000000,
        'monto_pagado' => 0,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_pago' => EstadoPagoOrden::Pendiente,
    ]);

    // 3. Cobrar orden con 50% Efectivo (500.000 Gs) y 50% Transferencia (500.000 Gs)
    $payResponse = $this->actingAs($cajero)->post(route('caja.payments.store'), [
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'orden_ids' => [$orden->id],
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 500000,
            ],
            [
                'metodo_pago' => 'transferencia',
                'monto' => 500000,
                'referencia_comprobante' => 'SIPAP-TRANSF-102938',
            ],
        ],
    ]);
    $payResponse->assertSessionHasNoErrors();

    // Validar orden pagada y completada
    $orden->refresh();
    expect((float) $orden->saldo_pendiente)->toBe(0.0);
    expect($orden->estado_pago)->toBe(EstadoPagoOrden::Pagado);
    expect($orden->estado_operativo)->toBe(EstadoOperativoOrden::Completada);

    // Validar balances de sesión
    $sesion->refresh();
    expect((float) $sesion->total_ingresos_efectivo)->toBe(500000.0);
    expect((float) $sesion->total_ingresos_otros)->toBe(500000.0);
    // Saldo esperado en efectivo: 500.000 apertura + 500.000 cobro efectivo = 1.000.000 Gs
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(1000000.0);

    // 4. Arqueo y cierre con monto exacto en efectivo (1.000.000 Gs)
    $closeResponse = $this->actingAs($cajero)->post(route('caja.close', $sesion->id), [
        'saldo_declarado_cierre' => 1000000,
        'observaciones' => 'Cierre de turno perfecto sin diferencias',
    ]);
    $closeResponse->assertSessionHasNoErrors();

    $sesion->refresh();
    expect($sesion->estado)->toBe(EstadoSesionCaja::Cerrada);
    expect((float) $sesion->saldo_declarado_cierre)->toBe(1000000.0);
    expect((float) $sesion->diferencia_arqueo)->toBe(0.0);
});

test('cashier can process payment choosing facturar_ahora which issues legal invoice immediately', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Cliente Facturado S.A.',
        'ruc_ci' => '80055443-1',
    ]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $cajero->id,
        'estado' => EstadoSesionCaja::Abierta,
        'monto_apertura_efectivo' => 100000,
        'saldo_esperado_efectivo' => 100000,
    ]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 330000,
        'saldo_pendiente' => 330000,
        'monto_pagado' => 0,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);

    OrdenItem::factory()->servicio()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'descripcion_historica' => 'Mantenimiento Completo',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 330000,
        'precio_final_unitario' => 330000,
        'subtotal_bruto' => 330000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $payload = [
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'orden_ids' => [$orden->id],
        'tipo_facturacion' => 'facturar_ahora',
        'factura_timbrado' => '12548900',
        'factura_establecimiento' => '001',
        'factura_punto_expedicion' => '001',
        'factura_numero' => '0000045',
        'factura_razon_social' => 'Cliente Facturado S.A.',
        'factura_ruc_ci' => '80055443-1',
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 330000,
            ],
        ],
    ];

    $response = $this->actingAs($cajero)->post(route('caja.payments.store'), $payload);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('caja.index'));
    $response->assertSessionHas('success', fn ($val) => str_contains($val, '001-001-0000045'));

    // Factura created in DB
    $factura = Factura::where('tenant_id', $tenant->id)->first();
    expect($factura)->not->toBeNull();
    expect($factura->numero_factura)->toBe('0000045');
    expect((float) $factura->total_factura)->toBe(330000.0);

    // Orden updated to facturado_total
    $orden->refresh();
    expect($orden->estado_pago)->toBe(EstadoPagoOrden::Pagado);
    expect($orden->estado_facturacion)->toBe(EstadoFacturacion::FacturadoTotal);

    // Imputacion linked to factura
    $imputacion = CobroImputacion::where('orden_id', $orden->id)->first();
    expect($imputacion)->not->toBeNull();
    expect($imputacion->factura_id)->toBe($factura->id);
});

test('cashier can process payment choosing no_facturar which leaves order as no_facturado', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $cajero->id,
        'estado' => EstadoSesionCaja::Abierta,
        'monto_apertura_efectivo' => 50000,
        'saldo_esperado_efectivo' => 50000,
    ]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 150000,
        'saldo_pendiente' => 150000,
        'monto_pagado' => 0,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);

    $payload = [
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'orden_ids' => [$orden->id],
        'tipo_facturacion' => 'no_facturar',
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 150000,
            ],
        ],
    ];

    $response = $this->actingAs($cajero)->post(route('caja.payments.store'), $payload);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('caja.index'));

    // No factura created
    expect(Factura::where('tenant_id', $tenant->id)->count())->toBe(0);

    // Orden is paid but NOT invoiced (will show in pending invoicing bucket)
    $orden->refresh();
    expect($orden->estado_pago)->toBe(EstadoPagoOrden::Pagado);
    expect($orden->estado_facturacion)->toBe(EstadoFacturacion::NoFacturado);

    $imputacion = CobroImputacion::where('orden_id', $orden->id)->first();
    expect($imputacion)->not->toBeNull();
    expect($imputacion->factura_id)->toBeNull();
});

test('cashier can accumulate charge directly from cash register without upfront payment', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'permite_cuenta_corriente' => true,
        'limite_credito' => 2000000,
        'saldo_pendiente_cache' => 100000,
    ]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $cajero->id,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 450000,
        'saldo_pendiente' => 450000,
        'monto_pagado' => 0,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);

    $payload = [
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'orden_ids' => [$orden->id],
        'tipo_facturacion' => 'acumular',
    ];

    $response = $this->actingAs($cajero)->post(route('caja.payments.store'), $payload);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('caja.index'));

    $orden->refresh();
    expect($orden->estado_pago)->toBe(EstadoPagoOrden::AcumuladoCuenta);
    expect($orden->estado_facturacion)->toBe(EstadoFacturacion::NoFacturado);

    $cliente->refresh();
    expect((float) $cliente->saldo_pendiente_cache)->toBe(550000.0);
});

test('cashier can query next suggested invoice number via JSON endpoint', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    // Crear una factura con número 0000020
    Factura::factory()->create([
        'tenant_id' => $tenant->id,
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'numero_factura' => '0000020',
    ]);

    $response = $this->actingAs($user)->get(route('facturas.next-number'));

    $response->assertOk()
        ->assertJson([
            'establecimiento' => '001',
            'punto_expedicion' => '001',
            'numero_factura' => '0000021',
            'nro_completo' => '001-001-0000021',
        ]);
});

test('cashier can create quick service choosing facturar_ahora which issues invoice immediately', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Empresa Rapida S.A.',
        'ruc_ci' => '80099887-1',
    ]);
    $servicio = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'precio_base' => 100000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $cajero->id,
        'estado' => EstadoSesionCaja::Abierta,
        'monto_apertura_efectivo' => 200000,
        'saldo_esperado_efectivo' => 200000,
    ]);

    $payload = [
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'items' => [
            [
                'tipo_item' => 'servicio',
                'catalogo_servicio_id' => $servicio->id,
                'cantidad' => 1,
                'precio_unitario_con_iva' => 100000,
            ],
        ],
        'tipo_facturacion' => 'facturar_ahora',
        'factura_timbrado' => '12548900',
        'factura_establecimiento' => '001',
        'factura_punto_expedicion' => '001',
        'factura_numero' => '0000099',
        'factura_razon_social' => 'Empresa Rapida S.A.',
        'factura_ruc_ci' => '80099887-1',
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 100000,
            ],
        ],
    ];

    $response = $this->actingAs($cajero)->post(route('caja.quick-service'), $payload);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('caja.index'));

    $factura = Factura::where('tenant_id', $tenant->id)->where('numero_factura', '0000099')->first();
    expect($factura)->not->toBeNull();
    expect((float) $factura->total_factura)->toBe(100000.0);

    $orden = Orden::where('tenant_id', $tenant->id)->latest('id')->first();
    expect($orden)->not->toBeNull();
    expect($orden->estado_pago)->toBe(EstadoPagoOrden::Pagado);
    expect($orden->estado_facturacion)->toBe(EstadoFacturacion::FacturadoTotal);
});

test('cashier can create quick service choosing acumular to customer credit line', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'permite_cuenta_corriente' => true,
        'limite_credito' => 1000000,
        'saldo_pendiente_cache' => 50000,
    ]);
    $servicio = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'precio_base' => 120000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $cajero->id,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $payload = [
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'items' => [
            [
                'tipo_item' => 'servicio',
                'catalogo_servicio_id' => $servicio->id,
                'cantidad' => 1,
                'precio_unitario_con_iva' => 120000,
            ],
        ],
        'tipo_facturacion' => 'acumular',
    ];

    $response = $this->actingAs($cajero)->post(route('caja.quick-service'), $payload);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('caja.index'));

    $orden = Orden::where('tenant_id', $tenant->id)->latest('id')->first();
    expect($orden)->not->toBeNull();
    expect($orden->estado_pago)->toBe(EstadoPagoOrden::AcumuladoCuenta);
    expect($orden->estado_facturacion)->toBe(EstadoFacturacion::NoFacturado);

    $cliente->refresh();
    expect((float) $cliente->saldo_pendiente_cache)->toBe(170000.0);
});

test('cashier can create quick service with item discounts and charge discounted total', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $servicio = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Alineación y Balanceo',
        'precio_base' => 150000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $cajero->id,
        'monto_apertura_efectivo' => 200000,
        'saldo_esperado_efectivo' => 200000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    // Item con descuento de 30.000 Gs. -> Precio final: 120.000 Gs.
    $payload = [
        'cliente_id' => $cliente->id,
        'sesion_caja_id' => $sesion->id,
        'items' => [
            [
                'tipo_item' => 'servicio',
                'catalogo_servicio_id' => $servicio->id,
                'cantidad' => 1,
                'precio_unitario_con_iva' => 150000,
                'descuento_monto' => 30000,
            ],
        ],
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 120000,
            ],
        ],
    ];

    $response = $this->actingAs($cajero)->post(route('caja.quick-service'), $payload);

    $response->assertSessionHasNoErrors();
    $orden = Orden::where('tenant_id', $tenant->id)->where('origen', 'taller')->first();
    expect($orden)->not->toBeNull();
    expect((float) $orden->subtotal_bruto)->toBe(150000.0);
    expect((float) $orden->descuento_total)->toBe(30000.0);
    expect((float) $orden->total_general)->toBe(120000.0);
    expect((float) $orden->saldo_pendiente)->toBe(0.0);
    expect($orden->estado_pago)->toBe(EstadoPagoOrden::Pagado);

    $sesion->refresh();
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(320000.0);
});

test('cashier can create quick service with total discount distributed proportionally across items', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $servicio = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Servicio A',
        'precio_base' => 100000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $servicioB = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Servicio B',
        'precio_base' => 100000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $cajero->id,
        'monto_apertura_efectivo' => 100000,
        'saldo_esperado_efectivo' => 100000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    // Subtotal: 200.000 Gs. Descuento al total: 50.000 Gs. -> Total a cobrar: 150.000 Gs.
    $payload = [
        'cliente_id' => $cliente->id,
        'sesion_caja_id' => $sesion->id,
        'descuento_total' => 50000,
        'items' => [
            [
                'tipo_item' => 'servicio',
                'catalogo_servicio_id' => $servicio->id,
                'cantidad' => 1,
                'precio_unitario_con_iva' => 100000,
            ],
            [
                'tipo_item' => 'servicio',
                'catalogo_servicio_id' => $servicioB->id,
                'cantidad' => 1,
                'precio_unitario_con_iva' => 100000,
            ],
        ],
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 150000,
            ],
        ],
    ];

    $response = $this->actingAs($cajero)->post(route('caja.quick-service'), $payload);

    $response->assertSessionHasNoErrors();
    $orden = Orden::where('tenant_id', $tenant->id)->where('origen', 'taller')->first();
    expect($orden)->not->toBeNull();
    expect((float) $orden->subtotal_bruto)->toBe(200000.0);
    expect((float) $orden->descuento_total)->toBe(50000.0);
    expect((float) $orden->total_general)->toBe(150000.0);
    expect($orden->estado_pago)->toBe(EstadoPagoOrden::Pagado);
});

test('cashier can apply item-level and total discounts to pending order in caja', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'subtotal_bruto' => 500000,
        'total_general' => 500000,
        'saldo_pendiente' => 500000,
    ]);

    $item1 = OrdenItem::create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'tipo_item' => 'servicio',
        'catalogo_servicio_id' => CatalogoServicio::factory()->create(['tenant_id' => $tenant->id])->id,
        'descripcion_historica' => 'Servicio Taller 1',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 200000,
        'descuento_monto' => 0,
        'precio_final_unitario' => 200000,
        'costo_unitario_historico' => 50000,
        'tasa_iva' => 10,
        'subtotal_bruto' => 200000,
        'subtotal_iva' => round(200000 / 11, 2),
        'subtotal_neto_sin_iva' => 200000 - round(200000 / 11, 2),
        'costo_total_historico' => 50000,
        'utilidad_bruta_con_iva' => 150000,
        'utilidad_bruta_sin_iva' => 150000 - round(200000 / 11, 2),
    ]);

    $item2 = OrdenItem::create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'tipo_item' => 'servicio',
        'catalogo_servicio_id' => CatalogoServicio::factory()->create(['tenant_id' => $tenant->id])->id,
        'descripcion_historica' => 'Servicio Taller 2',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 300000,
        'descuento_monto' => 0,
        'precio_final_unitario' => 300000,
        'costo_unitario_historico' => 80000,
        'tasa_iva' => 10,
        'subtotal_bruto' => 300000,
        'subtotal_iva' => round(300000 / 11, 2),
        'subtotal_neto_sin_iva' => 300000 - round(300000 / 11, 2),
        'costo_total_historico' => 80000,
        'utilidad_bruta_con_iva' => 220000,
        'utilidad_bruta_sin_iva' => 220000 - round(300000 / 11, 2),
    ]);

    // 1. Aplicar descuento por ítem a item1: 50.000 Gs.
    $response = $this->actingAs($cajero)->post(route('caja.orders.discount', $orden->id), [
        'tipo_descuento' => 'items',
        'items' => [
            ['id' => $item1->id, 'descuento_monto' => 50000],
        ],
    ]);
    $response->assertSessionHasNoErrors();
    $orden->refresh();
    expect((float) $orden->subtotal_bruto)->toBe(500000.0);
    expect((float) $orden->descuento_total)->toBe(50000.0);
    expect((float) $orden->total_general)->toBe(450000.0);
    expect((float) $orden->saldo_pendiente)->toBe(450000.0);

    // 2. Aplicar descuento al total: 100.000 Gs.
    $responseTotal = $this->actingAs($cajero)->post(route('caja.orders.discount', $orden->id), [
        'tipo_descuento' => 'total',
        'descuento_total' => 100000,
    ]);

    $responseTotal->assertSessionHasNoErrors();
    $orden->refresh();
    expect((float) $orden->descuento_total)->toBe(100000.0);
    expect((float) $orden->total_general)->toBe(400000.0);
    expect((float) $orden->saldo_pendiente)->toBe(400000.0);
});

test('cashier can charge pending order while applying discount in the same payment step', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $cajero->id,
        'monto_apertura_efectivo' => 100000,
        'saldo_esperado_efectivo' => 100000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'subtotal_bruto' => 300000,
        'total_general' => 300000,
        'saldo_pendiente' => 300000,
    ]);

    $item = OrdenItem::create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'tipo_item' => 'servicio',
        'catalogo_servicio_id' => CatalogoServicio::factory()->create(['tenant_id' => $tenant->id])->id,
        'descripcion_historica' => 'Servicio Único',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 300000,
        'descuento_monto' => 0,
        'precio_final_unitario' => 300000,
        'costo_unitario_historico' => 80000,
        'tasa_iva' => 10,
        'subtotal_bruto' => 300000,
        'subtotal_iva' => round(300000 / 11, 2),
        'subtotal_neto_sin_iva' => 300000 - round(300000 / 11, 2),
        'costo_total_historico' => 80000,
        'utilidad_bruta_con_iva' => 220000,
        'utilidad_bruta_sin_iva' => 220000 - round(300000 / 11, 2),
    ]);

    // Cobrar aplicando descuento de 50.000 Gs. en el mismo request de cobro
    $payload = [
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'orden_ids' => [$orden->id],
        'descuento' => [
            'tipo_descuento' => 'items',
            'items' => [
                ['id' => $item->id, 'descuento_monto' => 50000],
            ],
        ],
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 250000,
            ],
        ],
    ];

    $response = $this->actingAs($cajero)->post(route('caja.payments.store'), $payload);

    $response->assertSessionHasNoErrors();
    $orden->refresh();
    expect((float) $orden->descuento_total)->toBe(50000.0);
    expect((float) $orden->total_general)->toBe(250000.0);
    expect((float) $orden->saldo_pendiente)->toBe(0.0);
    expect($orden->estado_pago)->toBe(EstadoPagoOrden::Pagado);
});

test('cashier can pay a workshop order with null cliente_id assigning walk-in consumer automatically', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $cajero->id,
        'monto_apertura_efectivo' => 50000,
        'saldo_esperado_efectivo' => 50000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => null,
        'total_general' => 80000,
        'saldo_pendiente' => 80000,
        'monto_pagado' => 0,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_pago' => EstadoPagoOrden::Pendiente,
    ]);

    $response = $this->actingAs($cajero)->post(route('caja.payments.store'), [
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => null,
        'orden_ids' => [$orden->id],
        'metodos_pago' => [
            [
                'metodo_pago' => 'transferencia',
                'monto' => 80000,
            ],
        ],
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('caja.index'));
    $response->assertSessionHas('postCobro');

    $orden->refresh();
    expect($orden->estado_pago)->toBe(EstadoPagoOrden::Pagado);
    expect($orden->estado_operativo)->toBe(EstadoOperativoOrden::Completada);
    expect($orden->cliente_id)->not->toBeNull();

    $cobro = Cobro::where('tenant_id', $tenant->id)->first();
    expect($cobro)->not->toBeNull();
    expect((float) $cobro->monto_total_cobrado)->toBe(80000.0);
});
