<?php

use App\Enums\CargoEmpleado;
use App\Enums\EstadoOperativoOrden;
use App\Enums\RolUsuario;
use App\Enums\TipoCategoria;
use App\Enums\TipoCliente;
use App\Enums\TipoMarca;
use App\Models\CatalogoServicio;
use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Factura;
use App\Models\Marca;
use App\Models\Orden;
use App\Models\Presupuesto;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\SearchNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('search normalizer strips accents, guarani diacritics, and case consistently', function () {
    expect(SearchNormalizer::normalize('  José María Benítez  '))->toBe('jose maria benitez');
    expect(SearchNormalizer::normalize('Ñandé Irũ G̃uahẽ'))->toBe('nande iru guahe');
    expect(SearchNormalizer::normalize('ÁÉÍÓÚÜÑÇ'))->toBe('aeiouunc');
    expect(SearchNormalizer::escapeLike('100%_test!'))->toBe('100!%!_test!!');
});

test('all main module searches ignore accents and uppercase or lowercase differences', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
        'name' => 'Sofía Martínez',
    ]);

    $cliente = Cliente::create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'José María Benítez',
        'tipo_cliente' => TipoCliente::Particular,
        'ruc_ci' => '4567890-1',
    ]);

    $vehiculo = Vehiculo::create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'ABC123',
        'modelo' => 'Camión Híbrido',
        'mecanico_nombre' => 'Don Ramón Valdés',
    ]);

    $categoria = Categoria::create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cámaras y Válvulas',
        'tipo' => TipoCategoria::Cubierta,
    ]);

    $marca = Marca::create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Citroën',
        'tipo' => TipoMarca::Vehiculo,
    ]);

    $producto = Producto::create([
        'tenant_id' => $tenant->id,
        'categoria_id' => $categoria->id,
        'nombre' => 'Neumático Agrícola 100%',
        'codigo_sku' => 'NEU-001',
        'precio_venta_sugerido' => 500000,
        'tasa_iva' => 10,
        'stock_actual' => 5,
        'stock_minimo' => 1,
        'activo' => true,
    ]);

    Producto::create([
        'tenant_id' => $tenant->id,
        'categoria_id' => $categoria->id,
        'nombre' => 'Otro Producto Normal',
        'codigo_sku' => 'OTR-002',
        'precio_venta_sugerido' => 100000,
        'tasa_iva' => 10,
        'stock_actual' => 5,
        'stock_minimo' => 1,
        'activo' => true,
    ]);

    CatalogoServicio::create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Alineación 3D y Balanceo',
        'codigo' => 'SER-ALI',
        'precio_base' => 150000,
        'tasa_iva' => 10,
        'activo' => true,
    ]);

    Empleado::create([
        'tenant_id' => $tenant->id,
        'nombre_completo' => 'Raúl González',
        'documento_ci' => '3456789',
        'cargo' => CargoEmpleado::Mecanico,
        'activo' => true,
    ]);

    Proveedor::create([
        'tenant_id' => $tenant->id,
        'razon_social' => 'Distribuidora Ñeembucú S.A.',
        'ruc' => '80011223-4',
    ]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => 'taller',
        'estado_operativo' => EstadoOperativoOrden::EnProceso,
    ]);

    Presupuesto::create([
        'tenant_id' => $tenant->id,
        'numero_presupuesto' => 'PRE-0001',
        'nombre_cliente' => 'Óscar Báez',
        'vehiculo_info' => 'Camión Híbrido',
        'fecha_emision' => now(),
        'fecha_vencimiento' => now()->addDays(15),
        'validez_dias' => 15,
        'estado' => 'emitido',
        'total_general' => 150000,
        'created_by' => $admin->id,
    ]);

    Factura::create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'numero_factura' => '0000001',
        'timbrado' => '12345678',
        'fecha_emision' => now(),
        'condicion_venta' => 'contado',
        'razon_social_impresa' => 'Andrés Núñez',
        'ruc_ci_impreso' => '4567890-1',
        'total_iva_10' => 10000,
        'total_iva_5' => 0,
        'total_exento' => 0,
        'total_factura' => 110000,
        'estado' => 'emitida',
        'created_by' => $admin->id,
    ]);

    // Clientes: query without accents vs stored with accents
    $this->actingAs($admin)->get(route('clientes.index', ['search' => 'JOSE MARIA']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('clientes.data', 1));

    // Vehículos: search mechanic & model without accents
    $this->actingAs($admin)->get(route('vehiculos.index', ['search' => 'don ramon']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('vehiculos.data', 1));
    $this->actingAs($admin)->get(route('vehiculos.index', ['search' => 'CAMION HIBRIDO']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('vehiculos.data', 1));

    // Productos: search without accents AND with accents against unaccented/accented, plus literal '%'
    $this->actingAs($admin)->get(route('productos.index', ['search' => 'neumatico agricola']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('productos.data', 1));
    $this->actingAs($admin)->get(route('productos.index', ['search' => '100%']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('productos.data', 1)
            ->where('productos.data.0.id', $producto->id)
        );
    $this->actingAs($admin)->get(route('productos.index', ['search' => 'pródúctó normal']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('productos.data', 1));

    // Servicios
    $this->actingAs($admin)->get(route('servicios.index', ['search' => 'ALINEACION 3D']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('servicios.data', 1));

    // Empleados
    $this->actingAs($admin)->get(route('empleados.index', ['search' => 'raul gonzalez']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('empleados.data', 1));

    // Proveedores y Cuentas a Pagar
    $this->actingAs($admin)->get(route('proveedores.index', ['search' => 'neembucu']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('proveedores.data', 1));
    $this->actingAs($admin)->get(route('cuentas-pagar.index', ['search' => 'NEEMBUCU']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('proveedores.data', 1));

    // Órdenes de trabajo
    $this->actingAs($admin)->get(route('taller.index', ['search' => 'jose maria']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('ordenes.data', 1));

    // Presupuestos
    $this->actingAs($admin)->get(route('presupuestos.index', ['search' => 'oscar baez']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('presupuestos.data', 1));

    // Categorías y Marcas
    $this->actingAs($admin)->get(route('categorias.index', ['search' => 'camaras y valvulas']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('categorias.data', 1));
    $this->actingAs($admin)->get(route('marcas.index', ['search' => 'CITROEN']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('marcas.data', 1));

    // Facturación
    $this->actingAs($admin)->get(route('facturas.index', ['search' => 'andres nunez']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('facturas.data', 1));

    // Usuarios
    $this->actingAs($admin)->get(route('usuarios.index', ['search' => 'sofia martinez']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('users.data', 1));
});
