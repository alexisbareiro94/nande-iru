<?php

namespace Tests\Feature;

use App\Enums\RolUsuario;
use App\Enums\TipoCategoria;
use App\Enums\TipoMarca;
use App\Models\CatalogoServicio;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('role lectura can view operational modules but is strictly forbidden from mutations', function () {
    $tenant = Tenant::factory()->create();
    $userLectura = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Lectura,
    ]);

    $categoria = Categoria::create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubiertas Premium',
        'tipo' => TipoCategoria::Cubierta,
    ]);

    $marca = Marca::create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Continental',
        'tipo' => TipoMarca::Producto,
    ]);

    $proveedor = Proveedor::create([
        'tenant_id' => $tenant->id,
        'razon_social' => 'Distribuidora Mayorista S.A.',
        'ruc' => '80012345-6',
    ]);

    $producto = Producto::create([
        'tenant_id' => $tenant->id,
        'categoria_id' => $categoria->id,
        'marca_id' => $marca->id,
        'nombre' => 'Continental ContiSport 225/45 R17',
        'costo_unitario_actual' => 450000,
        'precio_venta_sugerido' => 650000,
        'stock_actual' => 12,
        'stock_minimo' => 4,
        'tasa_iva' => 10,
        'activo' => true,
    ]);

    $servicio = CatalogoServicio::create([
        'tenant_id' => $tenant->id,
        'categoria_id' => $categoria->id,
        'nombre' => 'Alineación Computarizada 3D',
        'precio_base' => 120000,
        'costo_operativo_estimado' => 30000,
        'tasa_iva' => 10,
        'activo' => true,
    ]);

    $cliente = Cliente::create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Transportes del Este S.A.',
        'ruc_ci' => '80098765-4',
    ]);

    $vehiculo = Vehiculo::create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'TEST123',
        'modelo' => 'Toyota Hilux',
    ]);

    // 1. Acceso de consulta permitido (200 OK)
    $this->actingAs($userLectura)->get(route('productos.index'))->assertOk();
    $this->actingAs($userLectura)->get(route('categorias.index'))->assertOk();
    $this->actingAs($userLectura)->get(route('marcas.index'))->assertOk();
    $this->actingAs($userLectura)->get(route('proveedores.index'))->assertOk();
    $this->actingAs($userLectura)->get(route('servicios.index'))->assertOk();
    $this->actingAs($userLectura)->get(route('compras.index'))->assertOk();
    $this->actingAs($userLectura)->get(route('kardex.index'))->assertOk();
    $this->actingAs($userLectura)->get(route('clientes.index'))->assertOk();
    $this->actingAs($userLectura)->get(route('clientes.show', $cliente->id))->assertOk();
    $this->actingAs($userLectura)->get(route('vehiculos.index'))->assertOk();
    $this->actingAs($userLectura)->get(route('taller.index'))->assertOk();

    // 2. Mutaciones estrictamente prohibidas en catálogo e inventario (403 Forbidden)
    $this->actingAs($userLectura)->post(route('productos.store'), [
        'nombre' => 'Producto Intento Lectura',
        'precio_venta_sugerido' => 100000,
        'costo_unitario_actual' => 50000,
    ])->assertForbidden();

    $this->actingAs($userLectura)->put(route('productos.update', $producto->id), [
        'nombre' => 'Producto Editado Lectura',
        'precio_venta_sugerido' => 700000,
        'costo_unitario_actual' => 500000,
    ])->assertForbidden();

    $this->actingAs($userLectura)->delete(route('productos.destroy', $producto->id))->assertForbidden();

    $this->actingAs($userLectura)->post(route('categorias.store'), [
        'nombre' => 'Categoria Lectura',
        'tipo' => 'cubierta',
    ])->assertForbidden();

    $this->actingAs($userLectura)->delete(route('categorias.destroy', $categoria->id))->assertForbidden();

    $this->actingAs($userLectura)->post(route('marcas.store'), [
        'nombre' => 'Marca Lectura',
        'tipo' => 'producto',
    ])->assertForbidden();

    $this->actingAs($userLectura)->delete(route('marcas.destroy', $marca->id))->assertForbidden();

    $this->actingAs($userLectura)->post(route('proveedores.store'), [
        'razon_social' => 'Proveedor Lectura',
        'ruc' => '1234567-8',
    ])->assertForbidden();

    $this->actingAs($userLectura)->delete(route('proveedores.destroy', $proveedor->id))->assertForbidden();

    $this->actingAs($userLectura)->post(route('servicios.store'), [
        'nombre' => 'Servicio Lectura',
        'precio_base' => 100000,
    ])->assertForbidden();

    $this->actingAs($userLectura)->delete(route('servicios.destroy', $servicio->id))->assertForbidden();

    $this->actingAs($userLectura)->get(route('compras.create'))->assertForbidden();
    $this->actingAs($userLectura)->post(route('compras.store'), [])->assertForbidden();
    $this->actingAs($userLectura)->post(route('kardex.adjust'), [])->assertForbidden();

    // 3. Mutaciones prohibidas en cartera y flota (403 Forbidden)
    $this->actingAs($userLectura)->post(route('clientes.store'), [
        'nombre_razon_social' => 'Cliente Lectura',
    ])->assertForbidden();

    $this->actingAs($userLectura)->put(route('clientes.update', $cliente->id), [
        'nombre_razon_social' => 'Cliente Modificado',
    ])->assertForbidden();

    $this->actingAs($userLectura)->delete(route('clientes.destroy', $cliente->id))->assertForbidden();

    $this->actingAs($userLectura)->post(route('vehiculos.store'), [
        'patente' => 'LEC001',
        'modelo' => 'Corolla',
    ])->assertForbidden();

    $this->actingAs($userLectura)->delete(route('vehiculos.destroy', $vehiculo->id))->assertForbidden();

    // 4. Prohibido crear órdenes en taller (403 Forbidden)
    $this->actingAs($userLectura)->get(route('taller.create'))->assertForbidden();
    $this->actingAs($userLectura)->post(route('taller.store'), [])->assertForbidden();

    // 5. Prohibido acceso a áreas administrativas, caja y auditoría (403 Forbidden)
    $this->actingAs($userLectura)->get(route('caja.index'))->assertForbidden();
    $this->actingAs($userLectura)->get(route('facturas.index'))->assertForbidden();
    $this->actingAs($userLectura)->get(route('configuracion.index'))->assertForbidden();
    $this->actingAs($userLectura)->get(route('reportes.index'))->assertForbidden();
    $this->actingAs($userLectura)->get(route('auditorias.index'))->assertForbidden();
    $this->actingAs($userLectura)->get(route('usuarios.index'))->assertForbidden();
    $this->actingAs($userLectura)->get(route('empleados.index'))->assertForbidden();
});

test('role vendedor can view catalogs and create work orders but cannot mutate inventory, catalogs or clients', function () {
    $tenant = Tenant::factory()->create();
    $vendedor = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Vendedor,
    ]);

    $cliente = Cliente::create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Cliente Mostrador S.A.',
        'ruc_ci' => '445566-7',
    ]);

    $vehiculo = Vehiculo::create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'VND001',
        'modelo' => 'Nissan Frontier',
    ]);

    $producto = Producto::factory()->create(['tenant_id' => $tenant->id]);
    $categoria = Categoria::factory()->create(['tenant_id' => $tenant->id]);
    $marca = Marca::factory()->create(['tenant_id' => $tenant->id]);
    $servicio = CatalogoServicio::factory()->create(['tenant_id' => $tenant->id]);

    // 1. Acceso de consulta permitido
    $this->actingAs($vendedor)->get(route('productos.index'))->assertOk();
    $this->actingAs($vendedor)->get(route('categorias.index'))->assertOk();
    $this->actingAs($vendedor)->get(route('marcas.index'))->assertOk();
    $this->actingAs($vendedor)->get(route('clientes.index'))->assertOk();
    $this->actingAs($vendedor)->get(route('vehiculos.index'))->assertOk();
    $this->actingAs($vendedor)->get(route('taller.index'))->assertOk();

    // 2. Vendedor NO puede alterar catálogo ni productos (403 Forbidden)
    $this->actingAs($vendedor)->post(route('productos.store'), [
        'nombre' => 'Producto Intento Vendedor',
        'precio_venta_sugerido' => 200000,
        'costo_unitario_actual' => 120000,
    ])->assertForbidden();

    $this->actingAs($vendedor)->put(route('productos.update', $producto->id), [
        'nombre' => 'Modificado',
    ])->assertForbidden();

    $this->actingAs($vendedor)->delete(route('productos.destroy', $producto->id))->assertForbidden();
    $this->actingAs($vendedor)->post(route('categorias.store'), ['nombre' => 'Cat'])->assertForbidden();
    $this->actingAs($vendedor)->post(route('marcas.store'), ['nombre' => 'Marca'])->assertForbidden();
    $this->actingAs($vendedor)->post(route('servicios.store'), ['nombre' => 'Serv'])->assertForbidden();
    $this->actingAs($vendedor)->post(route('kardex.adjust'), [])->assertForbidden();
    $this->actingAs($vendedor)->get(route('compras.create'))->assertForbidden();

    // 3. Vendedor NO puede crear, modificar ni eliminar clientes o vehículos
    $this->actingAs($vendedor)->post(route('clientes.store'), [
        'nombre_razon_social' => 'Cliente Vendedor Test',
    ])->assertForbidden();

    $this->actingAs($vendedor)->delete(route('clientes.destroy', $cliente->id))->assertForbidden();
    $this->actingAs($vendedor)->delete(route('vehiculos.destroy', $vehiculo->id))->assertForbidden();

    // 4. Vendedor SÍ puede entrar a crear orden de taller y registrarla
    $this->actingAs($vendedor)->get(route('taller.create'))->assertOk();

    $response = $this->actingAs($vendedor)->post(route('taller.store'), [
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'diagnostico_ingreso' => 'Cotización de cambio de cubiertas',
    ]);
    $response->assertRedirect();
});

test('role jefe_taller has full operational write access to inventory, catalogs, clients and vehicles', function () {
    $tenant = Tenant::factory()->create();
    $jefeTaller = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::JefeTaller,
    ]);

    $categoria = Categoria::factory()->create(['tenant_id' => $tenant->id]);
    $marca = Marca::factory()->create(['tenant_id' => $tenant->id, 'tipo' => TipoMarca::Producto]);

    // Jefe de Taller puede crear productos
    $response = $this->actingAs($jefeTaller)->post(route('productos.store'), [
        'nombre' => 'Cubierta Bridgestone Dueler',
        'codigo_sku' => 'BS-DUE-01',
        'medida_cubierta' => '265/65 R17',
        'categoria_id' => $categoria->id,
        'marca_id' => $marca->id,
        'costo_unitario_actual' => 800000,
        'precio_venta_sugerido' => 1100000,
        'stock_inicial' => 8,
        'stock_minimo' => 2,
        'tasa_iva' => 10,
        'activo' => true,
    ]);
    $response->assertRedirect();

    $producto = Producto::where('nombre', 'Cubierta Bridgestone Dueler')->first();
    expect($producto)->not->toBeNull();

    // Jefe de Taller puede crear clientes
    $responseCliente = $this->actingAs($jefeTaller)->post(route('clientes.store'), [
        'nombre_razon_social' => 'Estancia San Antonio',
        'ruc_ci' => '5566778-9',
        'telefono' => '0981112233',
    ]);
    $responseCliente->assertRedirect();

    $cliente = Cliente::where('nombre_razon_social', 'Estancia San Antonio')->first();
    expect($cliente)->not->toBeNull();

    // Jefe de Taller puede crear vehículos
    $responseVehiculo = $this->actingAs($jefeTaller)->post(route('vehiculos.store'), [
        'cliente_id' => $cliente->id,
        'patente' => 'SAN001',
        'modelo' => 'Hilux 4x4',
    ]);
    $responseVehiculo->assertRedirect();

    $vehiculo = Vehiculo::where('patente', 'SAN001')->first();
    expect($vehiculo)->not->toBeNull();
});

test('role admin has universal unrestricted access to all endpoints and operations', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    $this->actingAs($admin)->get(route('productos.index'))->assertOk();
    $this->actingAs($admin)->get(route('clientes.index'))->assertOk();
    $this->actingAs($admin)->get(route('vehiculos.index'))->assertOk();
    $this->actingAs($admin)->get(route('caja.index'))->assertOk();
    $this->actingAs($admin)->get(route('facturas.index'))->assertOk();
    $this->actingAs($admin)->get(route('reportes.index'))->assertOk();
    $this->actingAs($admin)->get(route('configuracion.index'))->assertOk();
    $this->actingAs($admin)->get(route('auditorias.index'))->assertOk();
    $this->actingAs($admin)->get(route('usuarios.index'))->assertOk();
});
