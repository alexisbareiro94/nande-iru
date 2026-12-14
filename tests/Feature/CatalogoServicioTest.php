<?php

use App\Models\CatalogoServicio;
use App\Models\Categoria;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing services catalog', function () {
    $response = $this->get(route('servicios.index'));

    $response->assertRedirect(route('login'));
});

test('authenticated user can view services of their tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Alineación Láser Delantera',
        'precio_base' => 120000,
    ]);
    CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Balanceo Computarizado por Rueda',
        'precio_base' => 35000,
    ]);

    $otherTenant = Tenant::factory()->create();
    CatalogoServicio::factory()->create([
        'tenant_id' => $otherTenant->id,
        'nombre' => 'Servicio Ajeno',
    ]);

    $response = $this->actingAs($user)->get(route('servicios.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventario/Servicios/Index')
            ->has('servicios.data', 2)
            ->where('servicios.data.0.nombre', 'Alineación Láser Delantera')
            ->where('servicios.data.1.nombre', 'Balanceo Computarizado por Rueda')
        );
});

test('user can search services by name or code', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Vulcanizado en Frío',
        'codigo' => 'SRV-VULC-01',
    ]);
    CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Rotación de Neumáticos',
        'codigo' => 'SRV-ROT-02',
    ]);

    $response = $this->actingAs($user)->get(route('servicios.index', ['search' => 'VULC']));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('servicios.data', 1)
            ->where('servicios.data.0.nombre', 'Vulcanizado en Frío')
        );
});

test('user can create a workshop service', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $categoria = Categoria::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->post(route('servicios.store'), [
        'nombre' => 'Parche Tip-Top Radial',
        'codigo' => 'SRV-PARCH-01',
        'categoria_id' => $categoria->id,
        'descripcion' => 'Desmontaje de neumático, aplicación de parche tip-top y vulcanizado químico.',
        'precio_base' => 45000,
        'costo_operativo_estimado' => 12000,
        'tasa_iva' => 10,
        'duracion_estimada_min' => 25,
        'activo' => true,
    ]);

    $response->assertRedirect();

    $this->assertDatabaseHas('catalogo_servicios', [
        'tenant_id' => $tenant->id,
        'nombre' => 'Parche Tip-Top Radial',
        'codigo' => 'SRV-PARCH-01',
        'precio_base' => 45000,
        'costo_operativo_estimado' => 12000,
        'duracion_estimada_min' => 25,
        'activo' => true,
    ]);
});

test('services can share the same name within a tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Alineación Completa',
        'codigo' => 'SRV-ALIN-01',
        'precio_base' => 120000,
    ]);

    $response = $this->actingAs($user)->post(route('servicios.store'), [
        'nombre' => 'Alineación Completa',
        'codigo' => 'SRV-ALIN-02',
        'precio_base' => 150000,
    ]);

    $response->assertRedirect();
    $response->assertSessionHasNoErrors();
    expect(CatalogoServicio::where('tenant_id', $tenant->id)->where('nombre', 'Alineación Completa')->count())->toBe(2);
});

test('user can update a workshop service', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $servicio = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Nombre Previo',
        'precio_base' => 50000,
    ]);

    $response = $this->actingAs($user)->put(route('servicios.update', $servicio), [
        'nombre' => 'Nombre Modificado',
        'precio_base' => 70000,
        'costo_operativo_estimado' => 20000,
        'tasa_iva' => 10,
        'duracion_estimada_min' => 40,
        'activo' => true,
    ]);

    $response->assertRedirect();

    $this->assertDatabaseHas('catalogo_servicios', [
        'id' => $servicio->id,
        'nombre' => 'Nombre Modificado',
        'precio_base' => 70000,
        'duracion_estimada_min' => 40,
    ]);
});

test('user can delete a workshop service', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $servicio = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
    ]);

    $response = $this->actingAs($user)->delete(route('servicios.destroy', $servicio));

    $response->assertRedirect();
    $this->assertDatabaseMissing('catalogo_servicios', ['id' => $servicio->id]);
});
