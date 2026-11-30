<?php

use App\Enums\TipoMarca;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing marcas', function () {
    $response = $this->get(route('marcas.index'));

    $response->assertRedirect(route('login'));
});

test('authenticated user can view marcas of their tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Marca::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Pirelli']);
    Marca::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Michelin']);

    $otherTenant = Tenant::factory()->create();
    Marca::factory()->create(['tenant_id' => $otherTenant->id, 'nombre' => 'Bridgestone']);

    $response = $this->actingAs($user)->get(route('marcas.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalogos/Marcas/Index')
            ->has('marcas.data', 2)
            ->where('marcas.data.0.nombre', 'Michelin')
            ->where('marcas.data.1.nombre', 'Pirelli')
        );
});

test('user can search marcas by name', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Marca::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Goodyear']);
    Marca::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Yokohama']);

    $response = $this->actingAs($user)->get(route('marcas.index', ['search' => 'good']));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('marcas.data', 1)
            ->where('marcas.data.0.nombre', 'Goodyear')
        );
});

test('user can create a valid marca', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->post(route('marcas.store'), [
        'nombre' => 'Continental',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('marcas', [
        'tenant_id' => $tenant->id,
        'nombre' => 'Continental',
    ]);
});

test('marca name must be unique per tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Marca::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Dunlop',
    ]);

    $response = $this->actingAs($user)->post(route('marcas.store'), [
        'nombre' => 'Dunlop',
    ]);

    $response->assertSessionHasErrors('nombre');
});

test('same marca name can exist across different tenants without collision', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $userB = User::factory()->create(['tenant_id' => $tenantB->id]);

    Marca::factory()->create([
        'tenant_id' => $tenantA->id,
        'nombre' => 'Pirelli',
    ]);

    $response = $this->actingAs($userB)->post(route('marcas.store'), [
        'nombre' => 'Pirelli',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('marcas', [
        'tenant_id' => $tenantB->id,
        'nombre' => 'Pirelli',
    ]);
});

test('user can update a marca', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $marca = Marca::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Firestone',
    ]);

    $response = $this->actingAs($user)->put(route('marcas.update', $marca), [
        'nombre' => 'Bridgestone-Firestone',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('marcas', [
        'id' => $marca->id,
        'nombre' => 'Bridgestone-Firestone',
    ]);
});

test('user can delete a marca without relations', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $marca = Marca::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Marca Temporal',
    ]);

    $response = $this->actingAs($user)->delete(route('marcas.destroy', $marca));

    $response->assertRedirect();
    $this->assertDatabaseMissing('marcas', ['id' => $marca->id]);
});

test('marca with associated products cannot be deleted', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $marca = Marca::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Michelin',
    ]);

    Producto::create([
        'tenant_id' => $tenant->id,
        'marca_id' => $marca->id,
        'nombre' => 'Cubierta Primacy 4',
        'precio_venta_sugerido' => 850000,
        'tasa_iva' => 10,
    ]);

    $response = $this->actingAs($user)->delete(route('marcas.destroy', $marca));

    $response->assertRedirect();
    $response->assertSessionHas('error');
    $this->assertDatabaseHas('marcas', ['id' => $marca->id]);
});

test('user can create a vehicle brand and filter by tipo', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->post(route('marcas.store'), [
        'nombre' => 'Toyota',
        'tipo' => TipoMarca::Vehiculo->value,
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('marcas', [
        'tenant_id' => $tenant->id,
        'nombre' => 'Toyota',
        'tipo' => TipoMarca::Vehiculo->value,
    ]);

    Marca::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Pirelli',
        'tipo' => TipoMarca::Producto,
    ]);

    // Filtrar por vehiculo
    $filterResponse = $this->actingAs($user)->get(route('marcas.index', ['tipo' => 'vehiculo']));
    $filterResponse->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('marcas.data', 1)
            ->where('marcas.data.0.nombre', 'Toyota')
        );
});
