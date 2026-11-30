<?php

use App\Enums\TipoMovimientoStock;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing products', function () {
    $response = $this->get(route('productos.index'));

    $response->assertRedirect(route('login'));
});

test('authenticated user can view products of their tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $p1 = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubierta Michelin 195/65 R15',
        'medida_cubierta' => '195/65 R15',
    ]);
    $p2 = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubierta Pirelli 205/55 R16',
        'medida_cubierta' => '205/55 R16',
    ]);

    $otherTenant = Tenant::factory()->create();
    Producto::factory()->create([
        'tenant_id' => $otherTenant->id,
        'nombre' => 'Cubierta Ajena 225/45 R17',
    ]);

    $response = $this->actingAs($user)->get(route('productos.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventario/Productos/Index')
            ->has('productos.data', 2)
            ->where('productos.data.0.nombre', 'Cubierta Michelin 195/65 R15')
            ->where('productos.data.1.nombre', 'Cubierta Pirelli 205/55 R16')
        );
});

test('user can search products by name, sku or tire size', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Scorpion ATR',
        'codigo_sku' => 'SCORP-001',
        'medida_cubierta' => '265/70 R16',
    ]);
    Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cinturato P7',
        'codigo_sku' => 'CINT-002',
        'medida_cubierta' => '205/55 R16',
    ]);

    $response = $this->actingAs($user)->get(route('productos.index', ['search' => '265/70']));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('productos.data', 1)
            ->where('productos.data.0.nombre', 'Scorpion ATR')
        );
});

test('user can filter products by low stock', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubierta con Stock Normal',
        'stock_actual' => 12,
        'stock_minimo' => 4,
    ]);
    Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubierta en Umbral Crítico',
        'stock_actual' => 2,
        'stock_minimo' => 4,
    ]);

    $response = $this->actingAs($user)->get(route('productos.index', ['bajo_stock' => 'true']));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('productos.data', 1)
            ->where('productos.data.0.nombre', 'Cubierta en Umbral Crítico')
        );
});

test('user can create a product with initial stock and it logs in kardex', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $categoria = Categoria::factory()->create(['tenant_id' => $tenant->id]);
    $marca = Marca::factory()->create(['tenant_id' => $tenant->id]);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->post(route('productos.store'), [
        'nombre' => 'Cubierta Bridgestone Turanza',
        'codigo_sku' => 'BR-TUR-1956515',
        'medida_cubierta' => '195/65 R15',
        'categoria_id' => $categoria->id,
        'marca_id' => $marca->id,
        'proveedor_habitual_id' => $proveedor->id,
        'costo_unitario_actual' => 380000,
        'precio_venta_sugerido' => 520000,
        'tasa_iva' => 10,
        'stock_minimo' => 4,
        'stock_inicial' => 10,
        'activo' => true,
    ]);

    $response->assertRedirect();

    $this->assertDatabaseHas('productos', [
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubierta Bridgestone Turanza',
        'codigo_sku' => 'BR-TUR-1956515',
        'medida_cubierta' => '195/65 R15',
        'stock_actual' => 10,
        'stock_minimo' => 4,
    ]);

    $producto = Producto::where('codigo_sku', 'BR-TUR-1956515')->firstOrFail();

    $this->assertDatabaseHas('movimientos_stock', [
        'tenant_id' => $tenant->id,
        'producto_id' => $producto->id,
        'tipo' => TipoMovimientoStock::AjustePositivo->value,
        'cantidad' => 10,
        'stock_resultante' => 10,
        'created_by' => $user->id,
    ]);
});

test('product sku must be unique per tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'codigo_sku' => 'SKU-EXISTING',
    ]);

    $response = $this->actingAs($user)->post(route('productos.store'), [
        'nombre' => 'Otro Producto',
        'codigo_sku' => 'SKU-EXISTING',
        'precio_venta_sugerido' => 300000,
    ]);

    $response->assertSessionHasErrors('codigo_sku');
});

test('user can update a product', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Nombre Viejo',
        'medida_cubierta' => '175/70 R13',
        'precio_venta_sugerido' => 250000,
    ]);

    $response = $this->actingAs($user)->put(route('productos.update', $producto), [
        'nombre' => 'Nombre Actualizado',
        'medida_cubierta' => '175/70 R14',
        'precio_venta_sugerido' => 280000,
        'tasa_iva' => 10,
        'stock_minimo' => 6,
        'activo' => true,
    ]);

    $response->assertRedirect();

    $this->assertDatabaseHas('productos', [
        'id' => $producto->id,
        'nombre' => 'Nombre Actualizado',
        'medida_cubierta' => '175/70 R14',
        'precio_venta_sugerido' => 280000,
        'stock_minimo' => 6,
    ]);
});

test('user can delete a product without order items', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
    ]);

    $response = $this->actingAs($user)->delete(route('productos.destroy', $producto));

    $response->assertRedirect();
    $this->assertSoftDeleted('productos', ['id' => $producto->id]);
});
