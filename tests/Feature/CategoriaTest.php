<?php

use App\Enums\TipoCategoria;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing categories', function () {
    $response = $this->get(route('categorias.index'));

    $response->assertRedirect(route('login'));
});

test('authenticated user can view categories of their tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $cat1 = Categoria::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Cubiertas Auto']);
    $cat2 = Categoria::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Alineación Láser']);

    $otherTenant = Tenant::factory()->create();
    $otherCat = Categoria::factory()->create(['tenant_id' => $otherTenant->id, 'nombre' => 'Otra Categoría Ajena']);

    $response = $this->actingAs($user)->get(route('categorias.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalogos/Categorias/Index')
            ->has('categorias.data', 2)
            ->where('categorias.data.0.nombre', 'Alineación Láser')
            ->where('categorias.data.1.nombre', 'Cubiertas Auto')
        );
});

test('user can search categories by name', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Categoria::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Cubiertas Pirelli']);
    Categoria::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Alineación 3D']);

    $response = $this->actingAs($user)->get(route('categorias.index', ['search' => 'Pirelli']));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('categorias.data', 1)
            ->where('categorias.data.0.nombre', 'Cubiertas Pirelli')
        );
});

test('user can filter categories by tipo', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Categoria::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Neumáticos Radiales',
        'tipo' => TipoCategoria::Cubierta->value,
    ]);
    Categoria::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Balanceo Dinámico',
        'tipo' => TipoCategoria::Servicio->value,
    ]);

    $response = $this->actingAs($user)->get(route('categorias.index', ['tipo' => 'cubierta']));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('categorias.data', 1)
            ->where('categorias.data.0.nombre', 'Neumáticos Radiales')
        );
});

test('user can create a valid category', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->post(route('categorias.store'), [
        'nombre' => 'Válvulas y Picos',
        'tipo' => TipoCategoria::Accesorio->value,
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('categorias', [
        'tenant_id' => $tenant->id,
        'nombre' => 'Válvulas y Picos',
        'tipo' => TipoCategoria::Accesorio->value,
    ]);
});

test('category name must be unique per tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Categoria::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubiertas Deportivas',
    ]);

    $response = $this->actingAs($user)->post(route('categorias.store'), [
        'nombre' => 'Cubiertas Deportivas',
        'tipo' => TipoCategoria::Cubierta->value,
    ]);

    $response->assertSessionHasErrors('nombre');
});

test('same category name can exist across different tenants', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $userB = User::factory()->create(['tenant_id' => $tenantB->id]);

    Categoria::factory()->create([
        'tenant_id' => $tenantA->id,
        'nombre' => 'Cubiertas Deportivas',
    ]);

    $response = $this->actingAs($userB)->post(route('categorias.store'), [
        'nombre' => 'Cubiertas Deportivas',
        'tipo' => TipoCategoria::Cubierta->value,
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('categorias', [
        'tenant_id' => $tenantB->id,
        'nombre' => 'Cubiertas Deportivas',
    ]);
});

test('user can update a category', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $categoria = Categoria::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Nombre Anterior',
        'tipo' => TipoCategoria::Cubierta->value,
    ]);

    $response = $this->actingAs($user)->put(route('categorias.update', $categoria), [
        'nombre' => 'Nombre Nuevo',
        'tipo' => TipoCategoria::InsumoTaller->value,
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('categorias', [
        'id' => $categoria->id,
        'nombre' => 'Nombre Nuevo',
        'tipo' => TipoCategoria::InsumoTaller->value,
    ]);
});

test('user can delete a category without associated products or services', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $categoria = Categoria::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Categoría Desechable',
    ]);

    $response = $this->actingAs($user)->delete(route('categorias.destroy', $categoria));

    $response->assertRedirect();
    $this->assertDatabaseMissing('categorias', ['id' => $categoria->id]);
});

test('category with associated products cannot be deleted', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $categoria = Categoria::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubiertas Especiales',
    ]);

    Producto::create([
        'tenant_id' => $tenant->id,
        'categoria_id' => $categoria->id,
        'nombre' => 'Cubierta 205/55 R16',
        'precio_venta_sugerido' => 450000,
        'tasa_iva' => 10,
    ]);

    $response = $this->actingAs($user)->delete(route('categorias.destroy', $categoria));

    $response->assertRedirect();
    $response->assertSessionHas('error');
    $this->assertDatabaseHas('categorias', ['id' => $categoria->id]);
});
