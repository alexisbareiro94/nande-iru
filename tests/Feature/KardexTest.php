<?php

use App\Enums\TipoMovimientoStock;
use App\Models\MovimientoStock;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing kardex', function () {
    $response = $this->get(route('kardex.index'));

    $response->assertRedirect(route('login'));
});

test('user can view kardex movements of their tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $producto = Producto::factory()->create(['tenant_id' => $tenant->id]);

    MovimientoStock::factory()->create([
        'tenant_id' => $tenant->id,
        'producto_id' => $producto->id,
        'tipo' => TipoMovimientoStock::AjustePositivo,
        'cantidad' => 5,
        'stock_resultante' => 5,
        'motivo' => 'Inventario inicial auditado',
    ]);

    $otherTenant = Tenant::factory()->create();
    $otherProd = Producto::factory()->create(['tenant_id' => $otherTenant->id]);
    MovimientoStock::factory()->create([
        'tenant_id' => $otherTenant->id,
        'producto_id' => $otherProd->id,
        'motivo' => 'Movimiento de otra empresa',
    ]);

    $response = $this->actingAs($user)->get(route('kardex.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventario/Kardex/Index')
            ->has('movimientos.data', 1)
            ->where('movimientos.data.0.motivo', 'Inventario inicial auditado')
        );
});

test('user can apply positive manual stock adjustment', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'stock_actual' => 10,
        'costo_unitario_actual' => 250000,
    ]);

    $response = $this->actingAs($user)->post(route('kardex.adjust'), [
        'producto_id' => $producto->id,
        'tipo' => TipoMovimientoStock::AjustePositivo->value,
        'cantidad' => 4,
        'motivo' => 'Encontradas 4 unidades no registradas en depósito 2',
    ]);

    $response->assertRedirect();

    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(14.0);

    $this->assertDatabaseHas('movimientos_stock', [
        'tenant_id' => $tenant->id,
        'producto_id' => $producto->id,
        'tipo' => TipoMovimientoStock::AjustePositivo->value,
        'cantidad' => 4,
        'stock_resultante' => 14,
        'created_by' => $user->id,
        'motivo' => 'Encontradas 4 unidades no registradas en depósito 2',
    ]);
});

test('user can apply negative manual stock adjustment', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'stock_actual' => 10,
    ]);

    $response = $this->actingAs($user)->post(route('kardex.adjust'), [
        'producto_id' => $producto->id,
        'tipo' => TipoMovimientoStock::AjusteNegativo->value,
        'cantidad' => 3,
        'motivo' => 'Merma por neumático cortado en traslado',
    ]);

    $response->assertRedirect();

    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(7.0);

    $this->assertDatabaseHas('movimientos_stock', [
        'tenant_id' => $tenant->id,
        'producto_id' => $producto->id,
        'tipo' => TipoMovimientoStock::AjusteNegativo->value,
        'cantidad' => 3,
        'stock_resultante' => 7,
    ]);
});

test('negative adjustment fails if requested quantity exceeds current stock', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'stock_actual' => 2,
    ]);

    $response = $this->actingAs($user)->post(route('kardex.adjust'), [
        'producto_id' => $producto->id,
        'tipo' => TipoMovimientoStock::AjusteNegativo->value,
        'cantidad' => 5,
        'motivo' => 'Salida mayor al stock',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error');

    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(2.0);
});

test('user can record internal workshop tire consumption', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'stock_actual' => 6,
    ]);

    $response = $this->actingAs($user)->post(route('kardex.adjust'), [
        'producto_id' => $producto->id,
        'tipo' => TipoMovimientoStock::ConsumoInterno->value,
        'cantidad' => 2,
        'motivo' => 'Uso en grúa de auxilio móvil del taller',
    ]);

    $response->assertRedirect();

    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(4.0);

    $this->assertDatabaseHas('movimientos_stock', [
        'tenant_id' => $tenant->id,
        'producto_id' => $producto->id,
        'tipo' => TipoMovimientoStock::ConsumoInterno->value,
        'cantidad' => 2,
        'stock_resultante' => 4,
    ]);
});
