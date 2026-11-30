<?php

use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\TipoCliente;
use App\Models\Cliente;
use App\Models\Orden;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use Database\Seeders\ClienteGrandeHistorialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing clientes', function () {
    $response = $this->get(route('clientes.index'));

    $response->assertRedirect(route('login'));
});

test('authenticated user can view clientes of their tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Empresa Alfa S.A.',
    ]);
    Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Empresa Beta S.R.L.',
    ]);

    $otherTenant = Tenant::factory()->create();
    Cliente::factory()->create([
        'tenant_id' => $otherTenant->id,
        'nombre_razon_social' => 'Empresa Ajena S.A.',
    ]);

    $response = $this->actingAs($user)->get(route('clientes.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Clientes/Index')
            ->has('clientes.data', 2)
            ->where('clientes.data.0.nombre_razon_social', 'Empresa Alfa S.A.')
            ->where('clientes.data.1.nombre_razon_social', 'Empresa Beta S.R.L.')
        );
});

test('user can search clientes by name, ruc or phone', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Transportes Guaraní',
        'ruc_ci' => '80055443-1',
    ]);
    Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Gomería Central',
        'ruc_ci' => '4433221',
    ]);

    $response = $this->actingAs($user)->get(route('clientes.index', ['search' => '80055443']));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('clientes.data', 1)
            ->where('clientes.data.0.nombre_razon_social', 'Transportes Guaraní')
        );
});

test('user can filter clientes by cuenta corriente and con saldo', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Cliente Con Saldo',
        'permite_cuenta_corriente' => true,
        'saldo_pendiente_cache' => 500000,
    ]);
    Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Cliente Sin Saldo',
        'permite_cuenta_corriente' => true,
        'saldo_pendiente_cache' => 0,
    ]);

    $response = $this->actingAs($user)->get(route('clientes.index', ['con_saldo' => true]));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('clientes.data', 1)
            ->where('clientes.data.0.nombre_razon_social', 'Cliente Con Saldo')
        );
});

test('user can view client show page with assigned fleet', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Distribuidora Chaco',
        'permite_cuenta_corriente' => true,
        'limite_credito' => 15000000,
    ]);

    Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'CHA100',
        'modelo' => 'Hilux',
    ]);

    $response = $this->actingAs($user)->get(route('clientes.show', $cliente));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Clientes/Show')
            ->where('cliente.nombre_razon_social', 'Distribuidora Chaco')
            ->has('cliente.vehiculos', 1)
            ->where('cliente.vehiculos.0.patente', 'CHA100')
        );
});

test('user can create a valid client with credit limit', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->post(route('clientes.store'), [
        'nombre_razon_social' => 'Flotas del Paraguay S.A.',
        'ruc_ci' => '80011223-9',
        'telefono' => '021 123456',
        'email' => 'admin@flotas.com.py',
        'direccion' => 'Avda. Mcal. López 450',
        'permite_cuenta_corriente' => true,
        'limite_credito' => 20000000,
        'notas' => 'Cliente VIP',
        'activo' => true,
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('clientes', [
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Flotas del Paraguay S.A.',
        'ruc_ci' => '80011223-9',
        'permite_cuenta_corriente' => true,
        'limite_credito' => 20000000,
    ]);
});

test('cliente ruc must be unique per tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'ruc_ci' => '80099999-1',
    ]);

    $response = $this->actingAs($user)->post(route('clientes.store'), [
        'nombre_razon_social' => 'Otro Cliente Duplicado',
        'ruc_ci' => '80099999-1',
    ]);

    $response->assertSessionHasErrors('ruc_ci');
});

test('same cliente ruc can exist in different tenants without collision', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $userB = User::factory()->create(['tenant_id' => $tenantB->id]);

    Cliente::factory()->create([
        'tenant_id' => $tenantA->id,
        'ruc_ci' => '80099999-1',
    ]);

    $response = $this->actingAs($userB)->post(route('clientes.store'), [
        'nombre_razon_social' => 'Cliente En Tenant B',
        'ruc_ci' => '80099999-1',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('clientes', [
        'tenant_id' => $tenantB->id,
        'ruc_ci' => '80099999-1',
    ]);
});

test('user can update a client', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Nombre Anterior',
        'limite_credito' => 5000000,
    ]);

    $response = $this->actingAs($user)->put(route('clientes.update', $cliente), [
        'nombre_razon_social' => 'Nombre Actualizado S.A.',
        'ruc_ci' => $cliente->ruc_ci,
        'limite_credito' => 12000000,
        'permite_cuenta_corriente' => true,
        'activo' => true,
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('clientes', [
        'id' => $cliente->id,
        'nombre_razon_social' => 'Nombre Actualizado S.A.',
        'limite_credito' => 12000000,
    ]);
});

test('user can delete a client without relations', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'saldo_pendiente_cache' => 0,
    ]);

    $response = $this->actingAs($user)->delete(route('clientes.destroy', $cliente));

    $response->assertRedirect(route('clientes.index'));
    $this->assertSoftDeleted('clientes', ['id' => $cliente->id]);
});

test('cliente with pending debt cannot be deleted', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'saldo_pendiente_cache' => 750000,
    ]);

    $response = $this->actingAs($user)->delete(route('clientes.destroy', $cliente));

    $response->assertRedirect();
    $response->assertSessionHas('error');
    $this->assertDatabaseHas('clientes', ['id' => $cliente->id, 'deleted_at' => null]);
});

test('cliente with vehicles assigned cannot be deleted', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'saldo_pendiente_cache' => 0,
    ]);

    Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
    ]);

    $response = $this->actingAs($user)->delete(route('clientes.destroy', $cliente));

    $response->assertRedirect();
    $response->assertSessionHas('error');
    $this->assertDatabaseHas('clientes', ['id' => $cliente->id, 'deleted_at' => null]);
});

test('client can be created and updated with tipo_cliente enum', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->post(route('clientes.store'), [
        'nombre_razon_social' => 'Taller Mecánico El Rayo',
        'tipo_cliente' => TipoCliente::TallerMecanico->value,
        'ruc_ci' => '4455667-1',
        'telefono' => '0981 123789',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('clientes', [
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Taller Mecánico El Rayo',
        'tipo_cliente' => TipoCliente::TallerMecanico->value,
    ]);

    $cliente = Cliente::where('tenant_id', $tenant->id)->where('ruc_ci', '4455667-1')->firstOrFail();
    expect($cliente->tipo_cliente)->toBe(TipoCliente::TallerMecanico);
});

test('client show page displays vehiculosAtendidos when client is a workshop that brought vehicles', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $dueno = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Dueño Particular Pedro',
    ]);

    $taller = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Taller Mecánico Don Ramón',
        'tipo_cliente' => TipoCliente::TallerMecanico,
    ]);

    Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $dueno->id,
        'mecanico_id' => $taller->id,
        'patente' => 'RAM777',
        'modelo' => 'Cruze 1.4T',
    ]);

    $response = $this->actingAs($user)->get(route('clientes.show', $taller));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Clientes/Show')
            ->where('cliente.nombre_razon_social', 'Taller Mecánico Don Ramón')
            ->has('cliente.vehiculos_atendidos', 1)
            ->where('cliente.vehiculos_atendidos.0.patente', 'RAM777')
            ->where('cliente.vehiculos_atendidos.0.cliente.nombre_razon_social', 'Dueño Particular Pedro')
        );
});

test('workshop client referenced as external mechanic in vehiculos cannot be deleted', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $dueno = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'saldo_pendiente_cache' => 0,
    ]);

    $taller = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'saldo_pendiente_cache' => 0,
        'tipo_cliente' => TipoCliente::TallerMecanico,
    ]);

    Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $dueno->id,
        'mecanico_id' => $taller->id,
    ]);

    $response = $this->actingAs($user)->delete(route('clientes.destroy', $taller));

    $response->assertRedirect();
    $response->assertSessionHas('error');
    $this->assertDatabaseHas('clientes', ['id' => $taller->id, 'deleted_at' => null]);
});

test('user can open clientes index with create modal requested and prefilled search data', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->get(route('clientes.index', [
        'crear' => 1,
        'busqueda' => 'Juan Pérez 4433221',
    ]));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Clientes/Index')
            ->where('abrirModalCrear', true)
            ->where('prefillData.busqueda', 'Juan Pérez 4433221')
        );
});

test('client show page returns consumption summary and order history excluding canceled orders from totals', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Transportes Paraguay S.A.',
    ]);

    $otroCliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
    ]);

    $vehiculo = Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'PYA123',
    ]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'created_by' => $user->id,
        'fecha_emision' => '2026-09-10 10:00:00',
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'total_general' => 500000,
        'monto_pagado' => 500000,
        'saldo_pendiente' => 0,
    ]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'created_by' => $user->id,
        'fecha_emision' => '2026-10-15 14:30:00',
        'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
        'estado_pago' => EstadoPagoOrden::Parcial,
        'total_general' => 300000,
        'monto_pagado' => 100000,
        'saldo_pendiente' => 200000,
    ]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'created_by' => $user->id,
        'fecha_emision' => '2026-10-20 09:00:00',
        'estado_operativo' => EstadoOperativoOrden::Anulada,
        'estado_pago' => EstadoPagoOrden::Anulado,
        'total_general' => 999000,
        'monto_pagado' => 0,
        'saldo_pendiente' => 0,
    ]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $otroCliente->id,
        'vehiculo_id' => null,
        'created_by' => $user->id,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'total_general' => 700000,
    ]);

    $response = $this->actingAs($user)->get(route('clientes.show', $cliente));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Clientes/Show')
            ->where('resumen_consumo.total_visitas', 2)
            ->where('resumen_consumo.ordenes_completadas', 1)
            ->where('resumen_consumo.ordenes_anuladas', 1)
            ->where('resumen_consumo.total_gastado', 800000)
            ->where('resumen_consumo.total_pagado', 600000)
            ->where('resumen_consumo.saldo_pendiente_periodo', 200000)
            ->where('resumen_consumo.ticket_promedio', 400000)
            ->where('resumen_consumo.primera_visita', '10/09/2026 10:00')
            ->where('resumen_consumo.ultima_visita', '15/10/2026 14:30')
            ->has('ordenes_historial.data', 3)
        );
});

test('client show page filters consumption summary and history by date range', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => null,
        'created_by' => $user->id,
        'fecha_emision' => '2026-08-05 08:00:00',
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'total_general' => 250000,
        'monto_pagado' => 250000,
    ]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => null,
        'created_by' => $user->id,
        'fecha_emision' => '2026-10-12 11:00:00',
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'total_general' => 450000,
        'monto_pagado' => 450000,
    ]);

    $response = $this->actingAs($user)->get(route('clientes.show', [
        'cliente' => $cliente,
        'fecha_desde' => '2026-10-01',
        'fecha_hasta' => '2026-10-31',
    ]));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Clientes/Show')
            ->where('resumen_consumo.total_visitas', 1)
            ->where('resumen_consumo.total_gastado', 450000)
            ->where('filtros_consumo.fecha_desde', '2026-10-01')
            ->where('filtros_consumo.fecha_hasta', '2026-10-31')
            ->has('ordenes_historial.data', 1)
        );
});

test('client show page rejects fecha_hasta earlier than fecha_desde', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->get(route('clientes.show', [
        'cliente' => $cliente,
        'fecha_desde' => '2026-10-20',
        'fecha_hasta' => '2026-10-01',
    ]));

    $response->assertSessionHasErrors('fecha_hasta');
});

test('clientes index includes visitas_count and total_gastado excluding canceled orders', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Cliente Frecuente',
    ]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => null,
        'created_by' => $user->id,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'total_general' => 350000,
    ]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => null,
        'created_by' => $user->id,
        'estado_operativo' => EstadoOperativoOrden::Anulada,
        'total_general' => 900000,
    ]);

    $response = $this->actingAs($user)->get(route('clientes.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Clientes/Index')
            ->where('clientes.data.0.visitas_count', 1)
            ->where('clientes.data.0.total_gastado', fn ($value) => (float) $value === 350000.0)
        );
});

test('user cannot view client from another tenant', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $userA = User::factory()->create(['tenant_id' => $tenantA->id]);
    $clienteB = Cliente::factory()->create(['tenant_id' => $tenantB->id]);

    $response = $this->actingAs($userA)->get(route('clientes.show', $clienteB));

    $response->assertNotFound();
});

test('cliente grande historial seeder populates 7 months of data idempotently', function () {
    $this->seed(ClienteGrandeHistorialSeeder::class);
    $this->seed(ClienteGrandeHistorialSeeder::class);

    $admin = User::where('email', 'admin@nandeiru.com')->firstOrFail();
    $cliente = Cliente::where('ruc_ci', '80077441-5')->firstOrFail();

    expect($cliente->vehiculos()->count())->toBe(6);
    expect($cliente->ordenes()->count())->toBe(32);
    expect($cliente->cobros()->count())->toBe(27);
    expect($cliente->facturas()->count())->toBeGreaterThanOrEqual(5);

    $response = $this->actingAs($admin)->get(route('clientes.show', $cliente));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Clientes/Show')
            ->where('resumen_consumo.total_visitas', 30)
            ->where('resumen_consumo.ordenes_anuladas', 2)
            ->where('resumen_consumo.total_gastado', fn ($total) => (float) $total > 50000000)
            ->has('ordenes_historial.data', 10)
        );
});
