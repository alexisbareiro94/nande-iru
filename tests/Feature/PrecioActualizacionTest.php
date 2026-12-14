<?php

use App\Enums\ModoMargenPrecio;
use App\Enums\RolUsuario;
use App\Enums\TipoMovimientoStock;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing precios page', function () {
    $this->get(route('precios.index'))
        ->assertRedirect(route('login'));
});

test('all authenticated roles can access precios page and analyze price lists', function (RolUsuario $rol) {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => $rol,
    ]);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('precios.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Inventario/Precios/Index'));

    $this->actingAs($user)
        ->postJson(route('precios.analyze'), [
            'proveedor_id' => $proveedor->id,
            'texto_lista' => "ARO 13\n▪️175/70R13 = 22$",
            'cotizacion_dolar' => 7500,
            'modo_margen' => ModoMargenPrecio::MantenerActual->value,
            'margen_porcentaje' => 30,
            'redondeo_gs' => 5000,
        ])
        ->assertOk()
        ->assertJsonPath('resumen.total_items_lista', 1);
})->with([
    RolUsuario::Admin,
    RolUsuario::JefeTaller,
    RolUsuario::Cajero,
    RolUsuario::Vendedor,
    RolUsuario::Lectura,
]);

test('analyze matches products by distributor ignoring brand and includes zero stock', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $distribuidorA = Proveedor::factory()->create(['tenant_id' => $tenant->id, 'razon_social' => 'Distribuidor A']);
    $distribuidorB = Proveedor::factory()->create(['tenant_id' => $tenant->id, 'razon_social' => 'Distribuidor B']);

    $marca1 = Marca::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'LingLong']);
    $marca2 = Marca::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Triangle']);

    // Dos marcas distintas del mismo distribuidor (uno con stock 0)
    $p1 = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_habitual_id' => $distribuidorA->id,
        'marca_id' => $marca1->id,
        'nombre' => 'Cubierta LingLong 175/70 R14',
        'medida_cubierta' => '175/70 R14',
        'costo_unitario_actual' => 200000,
        'precio_venta_sugerido' => 260000, // 30% margen actual
        'stock_actual' => 8,
    ]);

    $p2 = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_habitual_id' => $distribuidorA->id,
        'marca_id' => $marca2->id,
        'nombre' => 'Cubierta Triangle 175/70R14',
        'medida_cubierta' => '175/70R14',
        'costo_unitario_actual' => 180000,
        'precio_venta_sugerido' => 270000, // 50% margen actual
        'stock_actual' => 0,
    ]);

    // Misma medida pero de otro distribuidor: NO debe aparecer
    Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_habitual_id' => $distribuidorB->id,
        'marca_id' => $marca1->id,
        'medida_cubierta' => '175/70R14',
        'stock_actual' => 12,
    ]);

    // Cubierta con sufijo HT
    $pHt = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_habitual_id' => $distribuidorA->id,
        'marca_id' => $marca1->id,
        'nombre' => 'Cubierta 275/60R20 HT',
        'medida_cubierta' => '275/60R20 HT',
        'costo_unitario_actual' => 500000,
        'precio_venta_sugerido' => 650000, // 30% margen
        'stock_actual' => 4,
    ]);

    $texto = <<<'TEXT'
ARO 14
▪️175/70R14 = 31$
▪️165/60R14 = 20$

ARO 20
▪️275/60R20 HT = 82$
TEXT;

    $response = $this->actingAs($user)
        ->postJson(route('precios.analyze'), [
            'proveedor_id' => $distribuidorA->id,
            'texto_lista' => $texto,
            'cotizacion_dolar' => 7500,
            'modo_margen' => ModoMargenPrecio::MantenerActual->value,
            'margen_porcentaje' => 30,
            'redondeo_gs' => 5000,
        ])
        ->assertOk();

    $data = $response->json();

    // 31 * 7500 = 232500 -> redondeado a 5000 = 235000
    // p1 (30%): 235000 * 1.30 = 305500 -> redondeado arriba 5000 = 310000
    // p2 (50%): 235000 * 1.50 = 352500 -> redondeado arriba 5000 = 355000
    // pHt: 82 * 7500 = 615000; * 1.30 = 799500 -> redondeado arriba 5000 = 800000
    expect($data['coincidencias'])->toHaveCount(3)
        ->and($data['no_registrados'])->toHaveCount(1)
        ->and($data['no_registrados'][0]['medida_display'])->toBe('165/60R14')
        ->and($data['no_registrados'][0]['costo_nuevo_gs'])->toBe(150000)
        ->and($data['no_registrados'][0]['precio_venta_nuevo_gs'])->toBe(195000)
        ->and($data['resumen']['total_con_stock'])->toBe(2);

    $coincidenciasById = collect($data['coincidencias'])->keyBy('producto_id');

    expect($coincidenciasById->get($p1->id))->toMatchArray([
        'costo_nuevo_gs' => 235000,
        'precio_venta_nuevo_gs' => 310000,
        'tipo_coincidencia' => 'exacto',
    ]);

    expect($coincidenciasById->get($p2->id))->toMatchArray([
        'costo_nuevo_gs' => 235000,
        'precio_venta_nuevo_gs' => 355000,
        'stock_actual' => 0,
    ]);

    expect($coincidenciasById->get($pHt->id))->toMatchArray([
        'costo_nuevo_gs' => 615000,
        'precio_venta_nuevo_gs' => 800000,
        'tipo_coincidencia' => 'exacto',
    ]);
});

test('fixed percentage margin mode overrides individual margins', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id]);

    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_habitual_id' => $proveedor->id,
        'medida_cubierta' => '145/70R12',
        'costo_unitario_actual' => 150000,
        'precio_venta_sugerido' => 300000, // 100% previo
    ]);

    $response = $this->actingAs($user)
        ->postJson(route('precios.analyze'), [
            'proveedor_id' => $proveedor->id,
            'texto_lista' => '▪️145/70R12 = 25$',
            'cotizacion_dolar' => 7500,
            'modo_margen' => ModoMargenPrecio::PorcentajeFijo->value,
            'margen_porcentaje' => 25,
            'redondeo_gs' => 5000,
        ])
        ->assertOk();

    // 25 * 7500 = 187500 -> ceil 5000 = 190000; 190000 * 1.25 = 237500 -> ceil 5000 = 240000
    expect($response->json('coincidencias.0'))->toMatchArray([
        'producto_id' => $producto->id,
        'costo_nuevo_gs' => 190000,
        'precio_venta_nuevo_gs' => 240000,
        'margen_aplicado_porcentaje' => 25,
    ]);
});

test('persists last exchange rate without overwriting existing tenant config keys', function () {
    $tenant = Tenant::factory()->create([
        'configuracion' => [
            'ciudad' => 'Encarnación',
            'correo_empresa' => 'contacto@gomeria.com.py',
        ],
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->postJson(route('precios.analyze'), [
            'proveedor_id' => $proveedor->id,
            'texto_lista' => '▪️165/65R13 = 18$',
            'cotizacion_dolar' => 7680,
            'modo_margen' => ModoMargenPrecio::PorcentajeFijo->value,
            'margen_porcentaje' => 35,
            'redondeo_gs' => 1000,
        ])
        ->assertOk();

    $tenant->refresh();
    expect($tenant->configuracion['ciudad'])->toBe('Encarnación')
        ->and($tenant->configuracion['correo_empresa'])->toBe('contacto@gomeria.com.py')
        ->and((float) $tenant->configuracion['precios_cotizacion_dolar'])->toBe(7680.0)
        ->and($tenant->configuracion['precios_modo_margen'])->toBe('porcentaje_fijo')
        ->and((int) $tenant->configuracion['precios_redondeo_gs'])->toBe(1000);

    $this->actingAs($user)
        ->get(route('precios.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('configuracion.cotizacion_dolar', 7680)
            ->where('configuracion.modo_margen', 'porcentaje_fijo')
            ->where('configuracion.redondeo_gs', 1000)
            ->where('configuracion.ultimo_proveedor_id', $proveedor->id)
        );
});

test('bulk update updates selected products and records audit logs', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $p1 = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'costo_unitario_actual' => 180000,
        'precio_venta_sugerido' => 235000,
    ]);
    $p2 = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'costo_unitario_actual' => 200000,
        'precio_venta_sugerido' => 260000,
    ]);

    $this->actingAs($user)
        ->postJson(route('precios.bulk-update'), [
            'items' => [
                [
                    'producto_id' => $p1->id,
                    'costo_unitario_actual' => 235000,
                    'precio_venta_sugerido' => 310000,
                ],
            ],
            'cotizacion_dolar' => 7550,
        ])
        ->assertOk()
        ->assertJsonPath('actualizados', 1);

    $p1->refresh();
    $p2->refresh();

    expect((float) $p1->costo_unitario_actual)->toBe(235000.0)
        ->and((float) $p1->precio_venta_sugerido)->toBe(310000.0)
        ->and((float) $p2->costo_unitario_actual)->toBe(200000.0);

    $this->assertDatabaseHas('auditorias', [
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'evento' => 'actualizacion',
        'auditable_type' => Producto::class,
        'auditable_id' => $p1->id,
    ]);
});

test('cannot analyze or update products belonging to another tenant', function () {
    $tenantA = Tenant::factory()->create();
    $userA = User::factory()->create(['tenant_id' => $tenantA->id]);

    $tenantB = Tenant::factory()->create();
    $proveedorB = Proveedor::factory()->create(['tenant_id' => $tenantB->id]);
    $productoB = Producto::factory()->create([
        'tenant_id' => $tenantB->id,
        'proveedor_habitual_id' => $proveedorB->id,
        'costo_unitario_actual' => 100000,
        'precio_venta_sugerido' => 130000,
    ]);

    $this->actingAs($userA)
        ->postJson(route('precios.analyze'), [
            'proveedor_id' => $proveedorB->id,
            'texto_lista' => '▪️175/70R14 = 31$',
            'cotizacion_dolar' => 7500,
            'modo_margen' => ModoMargenPrecio::MantenerActual->value,
            'margen_porcentaje' => 30,
            'redondeo_gs' => 5000,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('proveedor_id');

    $this->actingAs($userA)
        ->postJson(route('precios.bulk-update'), [
            'items' => [
                [
                    'producto_id' => $productoB->id,
                    'costo_unitario_actual' => 999999,
                    'precio_venta_sugerido' => 999999,
                ],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.producto_id');

    expect((float) $productoB->fresh()->costo_unitario_actual)->toBe(100000.0);
});

test('user can quick-create an unregistered tire from price list with initial stock', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Vendedor,
    ]);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id]);
    $marca = Marca::factory()->create(['tenant_id' => $tenant->id]);
    $categoria = Categoria::factory()->create(['tenant_id' => $tenant->id, 'nombre' => 'Cubiertas']);

    $response = $this->actingAs($user)
        ->postJson(route('precios.productos.store'), [
            'nombre' => 'Cubierta 275/60R20 HT',
            'medida_cubierta' => '275/60R20 HT',
            'proveedor_habitual_id' => $proveedor->id,
            'marca_id' => $marca->id,
            'categoria_id' => $categoria->id,
            'costo_unitario_actual' => 615000,
            'precio_venta_sugerido' => 800000,
            'tasa_iva' => 10,
            'stock_inicial' => 4,
            'stock_minimo' => 2,
        ])
        ->assertCreated()
        ->assertJsonPath('producto.medida_cubierta', '275/60R20 HT');

    $productoId = $response->json('producto.id');

    $this->assertDatabaseHas('productos', [
        'id' => $productoId,
        'tenant_id' => $tenant->id,
        'proveedor_habitual_id' => $proveedor->id,
        'medida_cubierta' => '275/60R20 HT',
        'costo_unitario_actual' => 615000,
        'precio_venta_sugerido' => 800000,
        'stock_actual' => 4,
    ]);

    $this->assertDatabaseHas('movimientos_stock', [
        'tenant_id' => $tenant->id,
        'producto_id' => $productoId,
        'tipo' => TipoMovimientoStock::AjustePositivo->value,
        'cantidad' => 4,
    ]);
});
