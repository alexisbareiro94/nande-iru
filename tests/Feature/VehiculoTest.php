<?php

use App\Enums\EstadoOperativoOrden;
use App\Enums\RolUsuario;
use App\Enums\TipoCliente;
use App\Enums\TipoMarca;
use App\Models\ArchivoAdjunto;
use App\Models\CatalogoServicio;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Marca;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\OrdenTrabajo;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing vehiculos', function () {
    $response = $this->get(route('vehiculos.index'));

    $response->assertRedirect(route('login'));
});

test('authenticated user can view vehiculos of their tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'AAA111',
    ]);
    Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'BBB222',
    ]);

    $otherTenant = Tenant::factory()->create();
    $otherCliente = Cliente::factory()->create(['tenant_id' => $otherTenant->id]);
    Vehiculo::factory()->create([
        'tenant_id' => $otherTenant->id,
        'cliente_id' => $otherCliente->id,
        'patente' => 'CCC333',
    ]);

    $response = $this->actingAs($user)->get(route('vehiculos.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Vehiculos/Index')
            ->has('vehiculos.data', 2)
            ->where('vehiculos.data.0.patente', 'AAA111')
            ->where('vehiculos.data.1.patente', 'BBB222')
        );
});

test('user can search vehiculos by plate, model, or tire size', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'HIL123',
        'modelo' => 'Hilux 4x4',
        'medida_cubierta_habitual' => '265/65 R17',
    ]);
    Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'COR456',
        'modelo' => 'Corolla',
        'medida_cubierta_habitual' => '205/55 R16',
    ]);

    $response = $this->actingAs($user)->get(route('vehiculos.index', ['search' => '265/65']));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('vehiculos.data', 1)
            ->where('vehiculos.data.0.patente', 'HIL123')
        );
});

test('plate is normalized to uppercase and stripped of hyphens and spaces', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->post(route('vehiculos.store'), [
        'cliente_id' => $cliente->id,
        'patente' => 'abc - 123',
        'modelo' => 'Hilux Cabina Doble',
        'anio' => 2022,
        'medida_cubierta_habitual' => '265/70 R16',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('vehiculos', [
        'tenant_id' => $tenant->id,
        'patente' => 'ABC123',
        'modelo' => 'Hilux Cabina Doble',
    ]);
});

test('plate must be unique per tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'PAR123',
    ]);

    $response = $this->actingAs($user)->post(route('vehiculos.store'), [
        'cliente_id' => $cliente->id,
        'patente' => 'par-123',
        'modelo' => 'Otro Vehículo',
    ]);

    $response->assertSessionHasErrors('patente');
});

test('same plate can exist in different tenants without collision', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $clienteA = Cliente::factory()->create(['tenant_id' => $tenantA->id]);
    $clienteB = Cliente::factory()->create(['tenant_id' => $tenantB->id]);
    $userB = User::factory()->create(['tenant_id' => $tenantB->id]);

    Vehiculo::factory()->create([
        'tenant_id' => $tenantA->id,
        'cliente_id' => $clienteA->id,
        'patente' => 'PYG999',
    ]);

    $response = $this->actingAs($userB)->post(route('vehiculos.store'), [
        'cliente_id' => $clienteB->id,
        'patente' => 'PYG999',
        'modelo' => 'Camioneta Isuzu D-Max',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('vehiculos', [
        'tenant_id' => $tenantB->id,
        'patente' => 'PYG999',
    ]);
});

test('validation milestone: corporate client can be created with 3 assigned fleet vehicles', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $marca = Marca::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Toyota']);

    // 1. Dar de alta cliente corporativo
    $clienteResponse = $this->actingAs($user)->post(route('clientes.store'), [
        'nombre_razon_social' => 'Logística y Flotas del Chaco S.A.',
        'ruc_ci' => '80088776-5',
        'telefono' => '021 680-123',
        'email' => 'logistica@chaco.com.py',
        'permite_cuenta_corriente' => true,
        'limite_credito' => 50000000,
    ]);
    $clienteResponse->assertRedirect();

    $cliente = Cliente::where('tenant_id', $tenant->id)->where('ruc_ci', '80088776-5')->firstOrFail();

    // 2. Dar de alta 3 camionetas para la flota
    $camionetas = [
        ['patente' => 'flota-001', 'modelo' => 'Hilux 4x4 2.8', 'medida' => '265/65 R17'],
        ['patente' => 'flota 002', 'modelo' => 'Hilux 4x4 2.4', 'medida' => '265/65 R17'],
        ['patente' => 'FLOTA003', 'modelo' => 'Hilux Chasis', 'medida' => '225/70 R15'],
    ];

    foreach ($camionetas as $camioneta) {
        $vehiculoResponse = $this->actingAs($user)->post(route('vehiculos.store'), [
            'cliente_id' => $cliente->id,
            'marca_id' => $marca->id,
            'patente' => $camioneta['patente'],
            'modelo' => $camioneta['modelo'],
            'medida_cubierta_habitual' => $camioneta['medida'],
        ]);
        $vehiculoResponse->assertRedirect();
    }

    // Verificar unicidad y asignación de las 3 camionetas
    expect($cliente->vehiculos()->count())->toBe(3);
    $this->assertDatabaseHas('vehiculos', ['tenant_id' => $tenant->id, 'patente' => 'FLOTA001', 'cliente_id' => $cliente->id]);
    $this->assertDatabaseHas('vehiculos', ['tenant_id' => $tenant->id, 'patente' => 'FLOTA002', 'cliente_id' => $cliente->id]);
    $this->assertDatabaseHas('vehiculos', ['tenant_id' => $tenant->id, 'patente' => 'FLOTA003', 'cliente_id' => $cliente->id]);
});

test('user can update a vehicle', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $vehiculo = Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'ANT123',
        'kilometraje_actual' => 50000,
    ]);

    $response = $this->actingAs($user)->put(route('vehiculos.update', $vehiculo), [
        'cliente_id' => $cliente->id,
        'patente' => 'ANT-123',
        'modelo' => $vehiculo->modelo,
        'kilometraje_actual' => 55000,
        'color' => 'Gris Plata',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('vehiculos', [
        'id' => $vehiculo->id,
        'patente' => 'ANT123',
        'kilometraje_actual' => 55000,
        'color' => 'Gris Plata',
    ]);
});

test('user can delete a vehicle without work orders', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->delete(route('vehiculos.destroy', $vehiculo));

    $response->assertRedirect();
    $this->assertDatabaseMissing('vehiculos', ['id' => $vehiculo->id]);
});

test('vehicle with work orders cannot be deleted', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OT-0001',
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => 'taller',
        'created_by' => $user->id,
    ]);

    OrdenTrabajo::create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'vehiculo_id' => $vehiculo->id,
        'fecha_ingreso' => now(),
    ]);

    $response = $this->actingAs($user)->delete(route('vehiculos.destroy', $vehiculo));

    $response->assertRedirect();
    $response->assertSessionHas('error');
    $this->assertDatabaseHas('vehiculos', ['id' => $vehiculo->id]);
});

test('vehicle can be created and updated with both owner and external mechanic or workshop', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $dueno = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Dueño Particular Juan',
        'tipo_cliente' => TipoCliente::Particular,
    ]);
    $taller = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Taller Mecánico Don Ramón',
        'tipo_cliente' => TipoCliente::TallerMecanico,
        'telefono' => '0981 889900',
    ]);
    $marca = Marca::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Chevrolet',
        'tipo' => TipoMarca::Vehiculo,
    ]);

    // Crear vehículo con dueño y mecánico externo
    $response = $this->actingAs($user)->post(route('vehiculos.store'), [
        'cliente_id' => $dueno->id,
        'mecanico_id' => $taller->id,
        'mecanico_nombre' => 'Ramón Valdés',
        'mecanico_telefono' => '0981 889900',
        'marca_id' => $marca->id,
        'patente' => 'HJK 321',
        'modelo' => 'Onix Plus 1.0',
        'anio' => 2022,
        'observaciones' => 'Traído por tren delantero',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('vehiculos', [
        'tenant_id' => $tenant->id,
        'cliente_id' => $dueno->id,
        'mecanico_id' => $taller->id,
        'mecanico_nombre' => 'Ramón Valdés',
        'mecanico_telefono' => '0981 889900',
        'patente' => 'HJK321',
        'modelo' => 'Onix Plus 1.0',
    ]);

    $vehiculo = Vehiculo::where('tenant_id', $tenant->id)->where('patente', 'HJK321')->firstOrFail();
    expect($vehiculo->cliente->id)->toBe($dueno->id);
    expect($vehiculo->mecanico->id)->toBe($taller->id);

    // Actualizar datos del mecánico
    $updateResponse = $this->actingAs($user)->put(route('vehiculos.update', $vehiculo), [
        'cliente_id' => $dueno->id,
        'mecanico_id' => $taller->id,
        'mecanico_nombre' => 'Ramón Valdés (Hijo)',
        'mecanico_telefono' => '0981 999111',
        'patente' => 'HJK321',
        'modelo' => 'Onix Plus 1.0 Turbo',
    ]);

    $updateResponse->assertRedirect();
    $this->assertDatabaseHas('vehiculos', [
        'id' => $vehiculo->id,
        'mecanico_nombre' => 'Ramón Valdés (Hijo)',
        'mecanico_telefono' => '0981 999111',
        'modelo' => 'Onix Plus 1.0 Turbo',
    ]);
});

test('vehiculos index only returns vehicle brands and not tire product brands', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Marca::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Pirelli',
        'tipo' => TipoMarca::Producto,
    ]);
    Marca::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Michelin',
        'tipo' => TipoMarca::Producto,
    ]);
    Marca::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Toyota',
        'tipo' => TipoMarca::Vehiculo,
    ]);
    Marca::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Ford',
        'tipo' => TipoMarca::Vehiculo,
    ]);

    $response = $this->actingAs($user)->get(route('vehiculos.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('marcas', 2)
            ->where('marcas.0.nombre', 'Ford')
            ->where('marcas.1.nombre', 'Toyota')
        );
});

test('user can search vehiculos by external mechanic name or workshop', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $dueno = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $taller = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Taller Don Ramón Especialidades',
        'tipo_cliente' => TipoCliente::TallerMecanico,
    ]);

    Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $dueno->id,
        'mecanico_id' => $taller->id,
        'patente' => 'RAM123',
    ]);

    Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $dueno->id,
        'mecanico_id' => null,
        'patente' => 'OTR999',
    ]);

    $response = $this->actingAs($user)->get(route('vehiculos.index', ['search' => 'Don Ramón']));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('vehiculos.data', 1)
            ->where('vehiculos.data.0.patente', 'RAM123')
        );
});

test('guests are redirected to login when accessing vehiculos.show', function () {
    $tenant = Tenant::factory()->create();
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
    ]);

    $response = $this->get(route('vehiculos.show', $vehiculo));

    $response->assertRedirect(route('login'));
});

test('authenticated user can view vehiculo clinical file and history', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $marca = Marca::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Toyota',
        'tipo' => TipoMarca::Vehiculo,
    ]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Carlos Benítez',
        'telefono' => '0981 123456',
    ]);
    $vehiculo = Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'marca_id' => $marca->id,
        'patente' => 'ABC1234',
        'modelo' => 'Hilux 4x4',
        'kilometraje_actual' => 85000,
        'medida_cubierta_habitual' => '265/65 R17',
    ]);

    $tecnico = Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_completo' => 'Mario Gómez',
        'cargo' => 'alineador',
    ]);

    $productoCubierta = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubierta Bridgestone Dueler A/T',
        'medida_cubierta' => '265/65 R17',
    ]);

    $servicio = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Alineación 3D y Balanceo de 4 Ruedas',
    ]);

    // Crear una orden de trabajo finalizada
    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OT-202611-0001',
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'total_general' => 2500000,
        'fecha_emision' => now()->subMonths(2),
    ]);

    $ordenTrabajo = OrdenTrabajo::factory()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'vehiculo_id' => $vehiculo->id,
        'tecnico_principal_id' => $tecnico->id,
        'kilometraje_ingreso' => 85000,
        'proximo_servicio_km' => 95000,
        'diagnostico_ingreso' => 'Desgaste irregular en rueda delantera derecha',
        'trabajo_realizado' => 'Colocación de 2 cubiertas nuevas y alineación computarizada',
        'valores_alineacion' => [
            'delantero_izq' => ['camber' => '-0.5', 'toe' => '+0.1'],
            'delantero_der' => ['camber' => '-0.4', 'toe' => '+0.1'],
        ],
    ]);

    // Ítems de la orden
    OrdenItem::factory()->producto($productoCubierta->id)->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'descripcion_historica' => $productoCubierta->nombre,
        'cantidad' => 2,
        'precio_final_unitario' => 1100000,
        'subtotal_bruto' => 2200000,
    ]);

    OrdenItem::factory()->servicio($servicio->id)->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'descripcion_historica' => $servicio->nombre,
        'tecnico_ejecutor_id' => $tecnico->id,
        'cantidad' => 1,
        'precio_final_unitario' => 300000,
        'subtotal_bruto' => 300000,
    ]);

    // Foto adjunta
    ArchivoAdjunto::factory()->create([
        'tenant_id' => $tenant->id,
        'adjuntable_type' => OrdenTrabajo::class,
        'adjuntable_id' => $ordenTrabajo->id,
        'categoria_archivo' => 'ingreso',
        'nombre_original' => 'cubierta_desgastada.jpg',
        'ruta_storage' => 'ordenes/fotos/cubierta_desgastada.jpg',
    ]);

    $response = $this->actingAs($user)->get(route('vehiculos.show', $vehiculo));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Vehiculos/Show')
            ->where('vehiculo.id', $vehiculo->id)
            ->where('vehiculo.patente', 'ABC1234')
            ->where('metricas.total_visitas', 1)
            ->where('metricas.inversion_total', 2500000)
            ->where('metricas.total_cubiertas_instaladas', 2)
            ->where('metricas.total_servicios_ejecutados', 1)
            ->where('metricas.total_fotos', 1)
            ->has('timeline', 1)
            ->where('timeline.0.numero_orden', 'OT-202611-0001')
            ->where('timeline.0.tecnico_principal.nombre', 'Mario Gómez')
            ->where('timeline.0.items.0.nombre', 'Cubierta Bridgestone Dueler A/T')
            ->has('repuestos_cubiertas', 1)
            ->where('repuestos_cubiertas.0.nombre', 'Cubierta Bridgestone Dueler A/T')
            ->where('repuestos_cubiertas.0.cantidad_total', 2)
            ->has('servicios_resumen', 1)
            ->where('servicios_resumen.0.nombre', 'Alineación 3D y Balanceo de 4 Ruedas')
            ->has('galeria_fotos', 1)
            ->where('galeria_fotos.0.categoria', 'ingreso')
            ->where('mantenimiento_preventivo.proximo_km', 95000)
            ->where('mantenimiento_preventivo.estado', 'al_dia')
        );
});

test('user cannot access vehiculos.show of another tenant', function () {
    $tenantA = Tenant::factory()->create();
    $userA = User::factory()->create(['tenant_id' => $tenantA->id]);

    $tenantB = Tenant::factory()->create();
    $clienteB = Cliente::factory()->create(['tenant_id' => $tenantB->id]);
    $vehiculoB = Vehiculo::factory()->create([
        'tenant_id' => $tenantB->id,
        'cliente_id' => $clienteB->id,
        'patente' => 'EXT999',
    ]);

    $response = $this->actingAs($userA)->get(route('vehiculos.show', $vehiculoB));

    // BelongsToTenant global scope causes 404 or policy/controller check causes 403
    expect(in_array($response->status(), [403, 404]))->toBeTrue();
});

test('vehiculos.show calculates overdue preventive maintenance when mileage exceeded', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Transportes Del Este',
        'telefono' => '0981 999888',
    ]);
    $vehiculo = Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'FLT777',
        'modelo' => 'Canter 3.5',
        'kilometraje_actual' => 112000,
    ]);

    // Visita previa a los 100.000 km sin definir próximo km -> aplica regla automática (+10.000 = 110.000 km)
    // Como el rodado ya tiene 112.000 km, superó en 2.000 km -> debe estar vencido
    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'fecha_emision' => now()->subMonths(1),
    ]);

    OrdenTrabajo::factory()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'vehiculo_id' => $vehiculo->id,
        'kilometraje_ingreso' => 100000,
        'proximo_servicio_km' => null, // automático a 110.000
    ]);

    $response = $this->actingAs($user)->get(route('vehiculos.show', $vehiculo));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('mantenimiento_preventivo.estado', 'vencido')
            ->where('mantenimiento_preventivo.proximo_km', 110000)
            ->where('mantenimiento_preventivo.km_restantes', -2000)
            ->where('mantenimiento_preventivo.es_calculado_automatico', true)
            ->where('mantenimiento_preventivo.whatsapp_url', fn ($url) => ! empty($url) && str_contains($url, 'https://wa.me/595981999888'))
        );
});

test('vehiculos.show calculates monthly usage rate and estimates odometer with multiple visits', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'MULTI1',
        'modelo' => 'Cruze 1.4T',
        'kilometraje_actual' => 50000,
    ]);

    // Visita 1 hace 60 días a los 40.000 km
    $orden1 = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'fecha_emision' => now()->subDays(60),
    ]);
    OrdenTrabajo::factory()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden1->id,
        'vehiculo_id' => $vehiculo->id,
        'kilometraje_ingreso' => 40000,
    ]);

    // Visita 2 hace 30 días a los 42.000 km (recorrió 2.000 km en 30 días -> ~2.000 km/mes)
    $orden2 = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'fecha_emision' => now()->subDays(30),
    ]);
    OrdenTrabajo::factory()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden2->id,
        'vehiculo_id' => $vehiculo->id,
        'kilometraje_ingreso' => 42000,
    ]);

    $response = $this->actingAs($user)->get(route('vehiculos.show', $vehiculo));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('metricas.total_visitas', 2)
            ->where('metricas.ultimo_kilometraje', 42000)
            ->where('mantenimiento_preventivo.km_mensual_estimado', fn ($val) => $val >= 1800 && $val <= 2200)
            ->where('mantenimiento_preventivo.proximo_km', 52000) // 42.000 + 10.000
        );
});

test('user can create and update a vehicle without assigning a client or mechanic', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);

    $this->actingAs($user)->post(route('vehiculos.store'), [
        'cliente_id' => null,
        'mecanico_id' => null,
        'patente' => 'LIB 123',
        'modelo' => 'Corolla',
    ])->assertSessionHasNoErrors();

    $vehiculo = Vehiculo::where('tenant_id', $tenant->id)->where('patente', 'LIB123')->firstOrFail();
    expect($vehiculo->cliente_id)->toBeNull();
    expect($vehiculo->mecanico_id)->toBeNull();

    $this->actingAs($user)->put(route('vehiculos.update', $vehiculo), [
        'cliente_id' => null,
        'mecanico_id' => null,
        'patente' => 'LIB 123',
        'modelo' => 'Corolla Cross',
    ])->assertSessionHasNoErrors();

    $vehiculo->refresh();
    expect($vehiculo->modelo)->toBe('Corolla Cross');
    expect($vehiculo->cliente_id)->toBeNull();
    expect($vehiculo->mecanico_id)->toBeNull();
});
