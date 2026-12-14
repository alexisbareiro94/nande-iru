<?php

use App\Actions\Facturacion\ConsolidatePendingInvoiceAction;
use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\RolUsuario;
use App\Enums\TasaIva;
use App\Models\Cliente;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EndOfMonthInvoicingReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('cashier can accumulate an existing consumidor final order to a billing client without issuing an invoice and preserving original client', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Cajero]);

    $consumidorFinal = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Consumidor Final',
        'ruc_ci' => '44444401-7',
    ]);
    $empresa = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Transportes del Norte S.A.',
        'ruc_ci' => '80099999-1',
    ]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $consumidorFinal->id,
        'vehiculo_id' => null,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
        'total_general' => 220000,
    ]);

    $this->actingAs($cajero)
        ->post(route('facturas.acumular-cliente'), [
            'cliente_id' => $empresa->id,
            'orden_ids' => [$orden->id],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $orden->refresh();
    expect($orden->cliente_id)->toBe($consumidorFinal->id);
    expect($orden->cliente_facturacion_id)->toBe($empresa->id);
    expect($orden->acumulado_facturacion_at)->not->toBeNull();
    expect($orden->estado_facturacion)->toBe(EstadoFacturacion::NoFacturado);
});

test('orders from different original clients accumulated to one billing client can be consolidated into one legal invoice', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Cajero]);

    $clienteOriginal = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Chofer Particular',
        'ruc_ci' => '1234567',
    ]);
    $consumidorFinal = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Consumidor Final',
        'ruc_ci' => '44444401-7',
    ]);
    $empresaFacturacion = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Logística Guaraní S.R.L.',
        'ruc_ci' => '80055555-3',
    ]);

    $ord1 = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $clienteOriginal->id,
        'vehiculo_id' => null,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
        'total_general' => 110000,
    ]);
    OrdenItem::factory()->servicio()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $ord1->id,
        'descripcion_historica' => 'Alineación 3D',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 110000,
        'precio_final_unitario' => 110000,
        'subtotal_bruto' => 110000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $ord2 = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $consumidorFinal->id,
        'vehiculo_id' => null,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
        'total_general' => 330000,
    ]);
    OrdenItem::factory()->producto()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $ord2->id,
        'descripcion_historica' => 'Cubierta 195/65 R15',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 330000,
        'precio_final_unitario' => 330000,
        'subtotal_bruto' => 330000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $this->actingAs($cajero)
        ->post(route('facturas.acumular-cliente'), [
            'cliente_id' => $empresaFacturacion->id,
            'orden_ids' => [$ord1->id, $ord2->id],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    // No se puede facturar al cliente original mientras estén acumuladas a empresaFacturacion
    $consolidateAction = app(ConsolidatePendingInvoiceAction::class);
    expect(fn () => $consolidateAction->execute($tenant->id, $cajero->id, [
        'cliente_id' => $clienteOriginal->id,
        'timbrado' => '12548900',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'numero_factura' => '0000001',
        'orden_ids' => [$ord1->id],
    ]))->toThrow(DomainException::class);

    // Se consolidan juntas bajo empresaFacturacion
    $this->actingAs($cajero)
        ->post(route('facturas.consolidar'), [
            'cliente_id' => $empresaFacturacion->id,
            'timbrado' => '12548900',
            'establecimiento' => '001',
            'punto_expedicion' => '001',
            'numero_factura' => '0000001',
            'condicion_venta' => 'contado',
            'orden_ids' => [$ord1->id, $ord2->id],
        ])
        ->assertRedirect();

    $ord1->refresh();
    $ord2->refresh();

    expect($ord1->cliente_id)->toBe($clienteOriginal->id);
    expect($ord2->cliente_id)->toBe($consumidorFinal->id);
    expect($ord1->estado_facturacion)->toBe(EstadoFacturacion::FacturadoTotal);
    expect($ord2->estado_facturacion)->toBe(EstadoFacturacion::FacturadoTotal);

    $this->assertDatabaseHas('facturas', [
        'tenant_id' => $tenant->id,
        'cliente_id' => $empresaFacturacion->id,
        'numero_factura' => '0000001',
        'total_factura' => 440000,
    ]);
});

test('cashier can remove an order from billing accumulation without altering the order', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $empresa = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'cliente_facturacion_id' => $empresa->id,
        'acumulado_facturacion_at' => now(),
        'vehiculo_id' => null,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);

    $this->actingAs($admin)
        ->post(route('facturas.quitar-acumulacion'), [
            'orden_ids' => [$orden->id],
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $orden->refresh();
    expect($orden->cliente_facturacion_id)->toBeNull();
    expect($orden->acumulado_facturacion_at)->toBeNull();
    expect($orden->cliente_id)->toBe($cliente->id);
});

test('cashier can quick-create a billing client via JSON endpoint and duplicate RUC is rejected', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Cajero]);
    $vendedor = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Vendedor]);

    // Vendedor no tiene acceso al módulo de facturación
    $this->actingAs($vendedor)
        ->postJson(route('facturas.clientes-rapido'), [
            'nombre_razon_social' => 'Cliente No Autorizado',
            'ruc_ci' => '80011111-1',
        ])
        ->assertForbidden();

    // Cajero crea cliente rápido con éxito
    $response = $this->actingAs($cajero)
        ->postJson(route('facturas.clientes-rapido'), [
            'nombre_razon_social' => 'Flota Central S.A.',
            'ruc_ci' => '80077777-9',
            'telefono' => '0981555666',
            'tipo_cliente' => 'flota',
        ]);

    $response->assertCreated()
        ->assertJsonPath('cliente.nombre_razon_social', 'Flota Central S.A.')
        ->assertJsonPath('cliente.ruc_ci', '80077777-9');

    $this->assertDatabaseHas('clientes', [
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Flota Central S.A.',
        'ruc_ci' => '80077777-9',
    ]);

    // RUC duplicado en el mismo tenant debe fallar
    $this->actingAs($cajero)
        ->postJson(route('facturas.clientes-rapido'), [
            'nombre_razon_social' => 'Otra Razón',
            'ruc_ci' => '80077777-9',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ruc_ci']);
});

test('accumulation rejects cancelled orders, already invoiced orders, and cross-tenant resources', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $cajeroA = User::factory()->create(['tenant_id' => $tenantA->id, 'rol' => RolUsuario::Cajero]);

    $clienteA = Cliente::factory()->create(['tenant_id' => $tenantA->id]);
    $clienteB = Cliente::factory()->create(['tenant_id' => $tenantB->id]);

    $ordenAnulada = Orden::factory()->create([
        'tenant_id' => $tenantA->id,
        'cliente_id' => $clienteA->id,
        'vehiculo_id' => null,
        'estado_operativo' => EstadoOperativoOrden::Anulada,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);

    $ordenFacturada = Orden::factory()->create([
        'tenant_id' => $tenantA->id,
        'cliente_id' => $clienteA->id,
        'vehiculo_id' => null,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_facturacion' => EstadoFacturacion::FacturadoTotal,
    ]);

    $ordenTenantB = Orden::factory()->create([
        'tenant_id' => $tenantB->id,
        'cliente_id' => $clienteB->id,
        'vehiculo_id' => null,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);

    $this->actingAs($cajeroA)
        ->post(route('facturas.acumular-cliente'), [
            'cliente_id' => $clienteA->id,
            'orden_ids' => [$ordenAnulada->id],
        ])
        ->assertSessionHas('error');

    $this->actingAs($cajeroA)
        ->post(route('facturas.acumular-cliente'), [
            'cliente_id' => $clienteA->id,
            'orden_ids' => [$ordenFacturada->id],
        ])
        ->assertSessionHas('error');

    // Cross-tenant client or order rejected by validation
    $this->actingAs($cajeroA)
        ->post(route('facturas.acumular-cliente'), [
            'cliente_id' => $clienteB->id,
            'orden_ids' => [$ordenAnulada->id],
        ])
        ->assertSessionHasErrors(['cliente_id']);

    $this->actingAs($cajeroA)
        ->post(route('facturas.acumular-cliente'), [
            'cliente_id' => $clienteA->id,
            'orden_ids' => [$ordenTenantB->id],
        ])
        ->assertSessionHasErrors(['orden_ids.0']);
});

test('facturacion index returns grouped accumulated orders and unaccumulated orders separately', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Cajero]);

    $clienteOriginal = Cliente::factory()->create(['tenant_id' => $tenant->id, 'nombre_razon_social' => 'Cliente Taller']);
    $empresaAcumulada = Cliente::factory()->create(['tenant_id' => $tenant->id, 'nombre_razon_social' => 'Empresa Acumulada S.A.']);

    $ordAcumulada = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $clienteOriginal->id,
        'cliente_facturacion_id' => $empresaAcumulada->id,
        'acumulado_facturacion_at' => now(),
        'vehiculo_id' => null,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
        'total_general' => 150000,
    ]);
    OrdenItem::factory()->servicio()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $ordAcumulada->id,
        'cantidad' => 1,
        'precio_unitario_con_iva' => 150000,
        'precio_final_unitario' => 150000,
        'subtotal_bruto' => 150000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $ordSinAcumular = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $clienteOriginal->id,
        'cliente_facturacion_id' => null,
        'vehiculo_id' => null,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
        'total_general' => 90000,
    ]);

    $this->actingAs($cajero)
        ->get(route('facturas.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Facturacion/Index')
            ->has('gruposAcumulados', 1)
            ->where('gruposAcumulados.0.cliente_id', $empresaAcumulada->id)
            ->where('gruposAcumulados.0.ordenes_count', 1)
            ->where('gruposAcumulados.0.total_monto', 150000)
            ->has('ordenesSinAcumular', 1)
            ->where('ordenesSinAcumular.0.id', $ordSinAcumular->id)
            ->where('stats.clientes_acumulados_count', 1)
            ->where('stats.ordenes_acumuladas_count', 1)
            ->where('stats.ordenes_sin_acumular_count', 1)
        );
});

test('end of month reminder service groups accumulated orders by effective billing client', function () {
    $tenant = Tenant::factory()->create();
    $consumidorFinal = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Consumidor Final',
        'ruc_ci' => '44444401-7',
    ]);
    $empresa = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Flota Sur S.A.',
        'ruc_ci' => '80088888-2',
    ]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $consumidorFinal->id,
        'cliente_facturacion_id' => $empresa->id,
        'vehiculo_id' => null,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
        'total_general' => 500000,
    ]);

    $summary = app(EndOfMonthInvoicingReminderService::class)->getAccumulatedOrdersSummary($tenant->id);

    expect($summary['clientes_afectados_count'])->toBe(1);
    expect($summary['top_clientes'][0]['cliente_id'])->toBe($empresa->id);
    expect($summary['top_clientes'][0]['nombre_razon_social'])->toBe('Flota Sur S.A.');
});
