<?php

use App\Actions\Caja\AccumulateCustomerChargeAction;
use App\Actions\Caja\OpenCashSessionAction;
use App\Actions\Caja\ProcessCashRegisterPaymentAction;
use App\Actions\Facturacion\ConsolidatePendingInvoiceAction;
use App\Actions\Facturacion\VoidInvoiceAction;
use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\EstadoSesionCaja;
use App\Enums\TasaIva;
use App\Models\Caja;
use App\Models\Cliente;
use App\Models\CobroImputacion;
use App\Models\Factura;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing invoicing and credit accounts', function () {
    $this->get(route('facturas.index'))->assertRedirect(route('login'));
    $this->get(route('cuentas-corrientes.index'))->assertRedirect(route('login'));
});

test('accumulate customer charge action validates credit line and increments balance cache', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'permite_cuenta_corriente' => true,
        'limite_credito' => 1000000,
        'saldo_pendiente_cache' => 200000,
    ]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 500000,
        'saldo_pendiente' => 500000,
        'monto_pagado' => 0,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
    ]);

    $action = app(AccumulateCustomerChargeAction::class);
    $result = $action->execute($tenant->id, $user->id, $orden);

    expect($result->estado_pago)->toBe(EstadoPagoOrden::AcumuladoCuenta);
    $cliente->refresh();
    expect((float) $cliente->saldo_pendiente_cache)->toBe(700000.0);

    // Intentar acumular otra orden que exceda el límite (disponible: 300.000, orden: 400.000)
    $orden2 = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 400000,
        'saldo_pendiente' => 400000,
        'monto_pagado' => 0,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
    ]);

    expect(fn () => $action->execute($tenant->id, $user->id, $orden2))
        ->toThrow(DomainException::class);
});

test('milestone fase 6: consolidate 4 accumulated orders into 1 legal invoice with exact paraguayan VAT, and settle in cash register', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Transportes del Este S.A.',
        'ruc_ci' => '80012345-6',
        'permite_cuenta_corriente' => true,
        'limite_credito' => 10000000,
        'saldo_pendiente_cache' => 0,
    ]);
    $vehiculo = Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'ABC 123',
    ]);

    // Crear 4 órdenes acumuladas con distintos ítems (IVA 10%, IVA 5% y Exenta)
    $accumulateAction = app(AccumulateCustomerChargeAction::class);
    $ordenes = [];

    // Orden 1: Alineación 3D (IVA 10%) = 110.000 Gs.
    $ord1 = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 110000,
        'saldo_pendiente' => 110000,
        'monto_pagado' => 0,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);
    OrdenItem::factory()->servicio()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $ord1->id,
        'descripcion_historica' => 'Alineación y Balanceo 3D',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 110000,
        'precio_final_unitario' => 110000,
        'subtotal_bruto' => 110000,
        'tasa_iva' => TasaIva::Iva10,
    ]);
    $accumulateAction->execute($tenant->id, $user->id, $ord1);
    $ordenes[] = $ord1;

    // Orden 2: 2 Cubiertas Pirelli (IVA 10%) = 660.000 Gs.
    $ord2 = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 660000,
        'saldo_pendiente' => 660000,
        'monto_pagado' => 0,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);
    OrdenItem::factory()->producto()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $ord2->id,
        'descripcion_historica' => 'Cubierta 175/70 R13',
        'cantidad' => 2,
        'precio_unitario_con_iva' => 330000,
        'precio_final_unitario' => 330000,
        'subtotal_bruto' => 660000,
        'tasa_iva' => TasaIva::Iva10,
    ]);
    $accumulateAction->execute($tenant->id, $user->id, $ord2);
    $ordenes[] = $ord2;

    // Orden 3: Insumo especial (IVA 5%) = 210.000 Gs.
    $ord3 = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 210000,
        'saldo_pendiente' => 210000,
        'monto_pagado' => 0,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);
    OrdenItem::factory()->producto()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $ord3->id,
        'descripcion_historica' => 'Insumo Agropecuario Tasa Reducida',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 210000,
        'precio_final_unitario' => 210000,
        'subtotal_bruto' => 210000,
        'tasa_iva' => TasaIva::Iva5,
    ]);
    $accumulateAction->execute($tenant->id, $user->id, $ord3);
    $ordenes[] = $ord3;

    // Orden 4: Tasa / Certificado Peritaje Exenta = 50.000 Gs.
    $ord4 = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 50000,
        'saldo_pendiente' => 50000,
        'monto_pagado' => 0,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);
    OrdenItem::factory()->servicio()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $ord4->id,
        'descripcion_historica' => 'Inspección Municipal Exenta',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 50000,
        'precio_final_unitario' => 50000,
        'subtotal_bruto' => 50000,
        'tasa_iva' => TasaIva::Exenta,
    ]);
    $accumulateAction->execute($tenant->id, $user->id, $ord4);
    $ordenes[] = $ord4;

    // Total acumulado: 110.000 + 660.000 + 210.000 + 50.000 = 1.030.000 Gs.
    $cliente->refresh();
    expect((float) $cliente->saldo_pendiente_cache)->toBe(1030000.0);

    // =========================================================================
    // PARTE 1: Consolidar las 4 órdenes en 1 sola Factura preimpresa
    // =========================================================================
    $consolidateAction = app(ConsolidatePendingInvoiceAction::class);
    $factura = $consolidateAction->execute($tenant->id, $user->id, [
        'cliente_id' => $cliente->id,
        'timbrado' => '17482910',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'numero_factura' => '0000450',
        'condicion_venta' => 'credito',
        'orden_ids' => [$ord1->id, $ord2->id, $ord3->id, $ord4->id],
        'razon_social_impresa' => $cliente->nombre_razon_social,
        'ruc_ci_impreso' => $cliente->ruc_ci,
    ]);

    expect($factura)->toBeInstanceOf(Factura::class);
    expect($factura->nro_completo)->toBe('001-001-0000450');
    expect((float) $factura->total_factura)->toBe(1030000.0);

    // Subtotales:
    // Gravada 10%: 110.000 + 660.000 = 770.000 Gs.
    // Gravada 5%: 210.000 Gs.
    // Exenta: 50.000 Gs.
    expect((float) $factura->total_gravado_10)->toBe(770000.0);
    expect((float) $factura->total_gravado_5)->toBe(210000.0);
    expect((float) $factura->total_exento)->toBe(50000.0);

    // Liquidación IVA SET Paraguay:
    // IVA 10% = 770.000 / 11 = 70.000 Gs.
    // IVA 5% = 210.000 / 21 = 10.000 Gs.
    // Total IVA = 80.000 Gs.
    expect((float) $factura->total_iva_10)->toBe(70000.0);
    expect((float) $factura->total_iva_5)->toBe(10000.0);
    expect((float) $factura->total_iva)->toBe(80000.0);

    // Validar pivotes en factura_ordenes y factura_items
    expect($factura->ordenes()->count())->toBe(4);
    expect($factura->items()->count())->toBe(4);

    // Todas las 4 órdenes deben quedar marcadas como facturado_total
    foreach ($ordenes as $ord) {
        $ord->refresh();
        expect($ord->estado_facturacion)->toBe(EstadoFacturacion::FacturadoTotal);
    }

    // =========================================================================
    // PARTE 2: Cobro diferido de la Factura consolidada en Caja
    // =========================================================================
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $openAction = app(OpenCashSessionAction::class);
    $sesion = $openAction->execute($tenant->id, $user->id, [
        'caja_id' => $caja->id,
        'monto_apertura_efectivo' => 200000,
        'observaciones' => 'Apertura de turno',
    ]);

    $paymentAction = app(ProcessCashRegisterPaymentAction::class);
    $cobro = $paymentAction->execute($tenant->id, $user->id, [
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'factura_id' => $factura->id,
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 1030000,
            ],
        ],
        'observaciones' => 'Cancelación total de Factura 001-001-0000450',
    ]);

    expect((float) $cobro->monto_total_cobrado)->toBe(1030000.0);
    expect($cobro->imputaciones()->count())->toBe(4);

    // Validar que cada imputación apunta a la factura_id y a la orden correspondiente
    foreach ($cobro->imputaciones as $imp) {
        expect($imp->factura_id)->toBe($factura->id);
    }

    // Validar que las 4 órdenes quedaron con saldo 0 y estado pagado
    foreach ($ordenes as $ord) {
        $ord->refresh();
        expect((float) $ord->saldo_pendiente)->toBe(0.0);
        expect((float) $ord->monto_pagado)->toBe((float) $ord->total_general);
        expect($ord->estado_pago)->toBe(EstadoPagoOrden::Pagado);
        expect($ord->estado_operativo)->toBe(EstadoOperativoOrden::Completada);
    }

    // Saldo cliente queda en 0
    $cliente->refresh();
    expect((float) $cliente->saldo_pendiente_cache)->toBe(0.0);

    // Sesión de caja acumula el efectivo
    $sesion->refresh();
    expect((float) $sesion->total_ingresos_efectivo)->toBe(1030000.0);
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(1230000.0); // 200k + 1.030k
});

test('voiding an invoice resets linked orders billing status back to unbilled', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 300000,
        'saldo_pendiente' => 300000,
        'monto_pagado' => 0,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);
    OrdenItem::factory()->servicio()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'descripcion_historica' => 'Servicio prueba',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 300000,
        'precio_final_unitario' => 300000,
        'subtotal_bruto' => 300000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $consolidateAction = app(ConsolidatePendingInvoiceAction::class);
    $factura = $consolidateAction->execute($tenant->id, $user->id, [
        'cliente_id' => $cliente->id,
        'timbrado' => '88889999',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'numero_factura' => '0000123',
        'condicion_venta' => 'contado',
        'orden_ids' => [$orden->id],
    ]);

    $orden->refresh();
    expect($orden->estado_facturacion)->toBe(EstadoFacturacion::FacturadoTotal);

    // Anular factura
    $voidAction = app(VoidInvoiceAction::class);
    $voided = $voidAction->execute($tenant->id, $user->id, $factura);

    expect($voided->estado)->toBe('anulada');
    $orden->refresh();
    expect($orden->estado_facturacion)->toBe(EstadoFacturacion::NoFacturado);

    // No se puede anular dos veces
    expect(fn () => $voidAction->execute($tenant->id, $user->id, $factura))
        ->toThrow(DomainException::class);
});

test('duplicate invoice number within same tenant and timbrado throws domain exception', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $ord1 = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 100000,
        'saldo_pendiente' => 100000,
    ]);
    OrdenItem::factory()->servicio()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $ord1->id,
        'descripcion_historica' => 'Servicio 1',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 100000,
        'precio_final_unitario' => 100000,
        'subtotal_bruto' => 100000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $ord2 = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 150000,
        'saldo_pendiente' => 150000,
    ]);
    OrdenItem::factory()->servicio()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $ord2->id,
        'descripcion_historica' => 'Servicio 2',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 150000,
        'precio_final_unitario' => 150000,
        'subtotal_bruto' => 150000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $action = app(ConsolidatePendingInvoiceAction::class);
    $action->execute($tenant->id, $user->id, [
        'cliente_id' => $cliente->id,
        'timbrado' => '12345678',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'numero_factura' => '0000001',
        'orden_ids' => [$ord1->id],
    ]);

    expect(fn () => $action->execute($tenant->id, $user->id, [
        'cliente_id' => $cliente->id,
        'timbrado' => '12345678',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'numero_factura' => '0000001',
        'orden_ids' => [$ord2->id],
    ]))->toThrow(DomainException::class);
});

test('user can browse invoicing index with unbilled orders and stats', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);

    $response = $this->actingAs($user)->get(route('facturas.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Facturacion/Index')
            ->has('facturas')
            ->has('ordenesPendientes', 1)
            ->has('clientes')
            ->has('stats')
        );
});

test('user can consolidate orders via HTTP endpoint and view invoice details', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 200000,
        'saldo_pendiente' => 200000,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);
    OrdenItem::factory()->servicio()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'descripcion_historica' => 'Servicio Test',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 200000,
        'precio_final_unitario' => 200000,
        'subtotal_bruto' => 200000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $payload = [
        'cliente_id' => $cliente->id,
        'timbrado' => '99887766',
        'establecimiento' => '001',
        'punto_expedicion' => '002',
        'numero_factura' => '0000500',
        'condicion_venta' => 'credito',
        'orden_ids' => [$orden->id],
        'razon_social_impresa' => $cliente->nombre_razon_social,
        'ruc_ci_impreso' => $cliente->ruc_ci,
    ];

    $response = $this->actingAs($user)->post(route('facturas.consolidar'), $payload);

    $factura = Factura::where('tenant_id', $tenant->id)->first();
    expect($factura)->not->toBeNull();
    $response->assertRedirect(route('facturas.show', $factura));

    $showResponse = $this->actingAs($user)->get(route('facturas.show', $factura));
    $showResponse->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Facturacion/Show')
            ->where('factura.id', $factura->id)
            ->where('factura.timbrado', '99887766')
        );
});

test('user can browse credit account portfolio and customer statement', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'permite_cuenta_corriente' => true,
        'limite_credito' => 5000000,
        'saldo_pendiente_cache' => 1500000,
    ]);

    // Portfolio index
    $indexResponse = $this->actingAs($user)->get(route('cuentas-corrientes.index'));
    $indexResponse->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Clientes/CuentasCorrientesIndex')
            ->has('clientes.data', 1)
            ->where('stats.total_deuda_acumulada', 1500000)
            ->where('stats.clientes_con_saldo', 1)
        );

    // Customer statement show
    $showResponse = $this->actingAs($user)->get(route('clientes.cuenta-corriente', $cliente));
    $showResponse->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Clientes/CuentaCorriente')
            ->where('cliente.id', $cliente->id)
            ->where('metrics.saldo_pendiente', 1500000)
            ->where('metrics.limite_credito', 5000000)
            ->where('metrics.credito_disponible', 3500000)
            ->where('metrics.porcentaje_uso', 30)
        );
});

test('cashier can pay in cash register and then issue a legal invoice for that paid order', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Transportes Guaraní S.A.',
        'ruc_ci' => '80012345-6',
    ]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $user->id,
        'monto_apertura_efectivo' => 200000,
        'saldo_esperado_efectivo' => 200000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'total_general' => 70000,
        'saldo_pendiente' => 70000,
        'monto_pagado' => 0,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);

    OrdenItem::factory()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'descripcion_historica' => 'Alineación y Balanceo Láser',
        'cantidad' => 1,
        'precio_final_unitario' => 70000,
        'subtotal_bruto' => 70000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    // 1. Cobrar en mostrador (sin factura previa)
    $payResponse = $this->actingAs($user)->post(route('caja.payments.store'), [
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'orden_ids' => [$orden->id],
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 70000,
            ],
        ],
    ]);

    $payResponse->assertSessionHasNoErrors();
    $payResponse->assertRedirect(route('caja.index'));
    $payResponse->assertSessionHas('postCobro');

    $postCobro = session('postCobro');
    expect((float) $postCobro['monto_total'])->toEqual(70000.0);
    expect($postCobro['orden_ids'])->toBe([$orden->id]);

    $orden->refresh();
    expect($orden->estado_pago)->toBe(EstadoPagoOrden::Pagado);
    expect($orden->estado_facturacion)->toBe(EstadoFacturacion::NoFacturado);

    // 2. Desde el modal post-cobro, emitir factura legal
    $invoiceResponse = $this->actingAs($user)->post(route('facturas.consolidar'), [
        'cliente_id' => $cliente->id,
        'timbrado' => '12345678',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'numero_factura' => '0000099',
        'condicion_venta' => 'contado',
        'orden_ids' => [$orden->id],
        'razon_social_impresa' => $cliente->nombre_razon_social,
        'ruc_ci_impreso' => $cliente->ruc_ci,
    ]);

    $invoiceResponse->assertSessionHasNoErrors();

    $orden->refresh();
    expect($orden->estado_facturacion)->toBe(EstadoFacturacion::FacturadoTotal);

    $factura = Factura::where('tenant_id', $tenant->id)->where('numero_factura', '0000099')->first();
    expect($factura)->not->toBeNull();
    expect((float) $factura->total_factura)->toBe(70000.0);
    expect($factura->condicion_venta)->toBe('contado');

    // CobroImputacion debe haber quedado vinculada a la factura
    $imputacion = CobroImputacion::where('tenant_id', $tenant->id)
        ->where('orden_id', $orden->id)
        ->first();
    expect($imputacion->factura_id)->toBe($factura->id);
});
