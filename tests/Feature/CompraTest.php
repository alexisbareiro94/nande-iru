<?php

use App\Enums\RolUsuario;
use App\Enums\TipoMovimientoStock;
use App\Models\Compra;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing purchases', function () {
    $response = $this->get(route('compras.index'));

    $response->assertRedirect(route('login'));
});

test('user can view purchases list and create page', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id]);

    Compra::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'nro_factura_compra' => '001-001-0001111',
    ]);

    $responseIndex = $this->actingAs($user)->get(route('compras.index'));
    $responseIndex->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventario/Compras/Index')
            ->has('compras.data', 1)
        );

    $responseCreate = $this->actingAs($user)->get(route('compras.create'));
    $responseCreate->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventario/Compras/Create')
            ->has('proveedores')
            ->has('productos')
        );
});

test('milestone fase 2: registrar la compra de 8 cubiertas a un proveedor, constatar incremento de stock y actualizacion del costo de reposicion', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $proveedor = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'razon_social' => 'Distribuidora Mayorista de Cubiertas S.A.',
        'ruc' => '80012345-6',
    ]);

    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubierta Pirelli Cinturato P7',
        'medida_cubierta' => '205/55 R16',
        'stock_actual' => 0,
        'stock_minimo' => 4,
        'costo_unitario_actual' => 300000,
        'proveedor_habitual_id' => null,
    ]);

    $response = $this->actingAs($user)->post(route('compras.store'), [
        'proveedor_id' => $proveedor->id,
        'nro_factura_compra' => '001-001-0004589',
        'fecha_compra' => '2026-11-02',
        'condicion_compra' => 'contado',
        'items' => [
            [
                'producto_id' => $producto->id,
                'cantidad' => 8,
                'costo_unitario_compra' => 450000,
                'tasa_iva' => 10,
            ],
        ],
    ]);

    $compra = Compra::where('nro_factura_compra', '001-001-0004589')
        ->where('tenant_id', $tenant->id)
        ->firstOrFail();

    $response->assertRedirect(route('compras.show', $compra));

    // 1. Assert Compra record and totals
    $totalEsperado = 8 * 450000; // 3.600.000
    $ivaEsperado = round($totalEsperado / 11, 2); // 327.272,73
    $subtotalNetoEsperado = round($totalEsperado - $ivaEsperado, 2);

    expect((float) $compra->total)->toBe((float) $totalEsperado)
        ->and((float) $compra->monto_iva)->toBe((float) $ivaEsperado)
        ->and((float) $compra->subtotal_neto)->toBe((float) $subtotalNetoEsperado)
        ->and($compra->created_by)->toBe($user->id);

    // 2. Assert CompraItem record
    $this->assertDatabaseHas('compra_items', [
        'compra_id' => $compra->id,
        'producto_id' => $producto->id,
        'cantidad' => 8,
        'costo_unitario_compra' => 450000,
        'subtotal' => $totalEsperado,
    ]);

    // 3. Assert Product stock increment and replacement cost update
    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(8.0)
        ->and((float) $producto->costo_unitario_actual)->toBe(450000.0)
        ->and($producto->proveedor_habitual_id)->toBe($proveedor->id);

    // 4. Assert immutable Kardex movement entry
    $this->assertDatabaseHas('movimientos_stock', [
        'tenant_id' => $tenant->id,
        'producto_id' => $producto->id,
        'tipo' => TipoMovimientoStock::Compra->value,
        'cantidad' => 8,
        'stock_resultante' => 8,
        'costo_unitario_momento' => 450000,
        'origen_type' => Compra::class,
        'origen_id' => $compra->id,
        'created_by' => $user->id,
    ]);

    // 5. Assert user can view purchase detail page
    $responseShow = $this->actingAs($user)->get(route('compras.show', $compra));
    $responseShow->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventario/Compras/Show')
            ->where('compra.nro_factura_compra', '001-001-0004589')
            ->has('compra.items', 1)
        );
});

test('cannot purchase products belonging to another tenant', function () {
    $tenantA = Tenant::factory()->create();
    $userA = User::factory()->create(['tenant_id' => $tenantA->id]);
    $proveedorA = Proveedor::factory()->create(['tenant_id' => $tenantA->id]);

    $tenantB = Tenant::factory()->create();
    $productoB = Producto::factory()->create(['tenant_id' => $tenantB->id]);

    $response = $this->actingAs($userA)->post(route('compras.store'), [
        'proveedor_id' => $proveedorA->id,
        'nro_factura_compra' => '001-001-0009999',
        'fecha_compra' => '2026-11-02',
        'items' => [
            [
                'producto_id' => $productoB->id,
                'cantidad' => 4,
                'costo_unitario_compra' => 200000,
            ],
        ],
    ]);

    $response->assertSessionHasErrors('items.0.producto_id');
});

test('user with authorized role can cancel a purchase and revert stock with contra-asiento in kardex', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id]);

    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'stock_actual' => 0,
        'costo_unitario_actual' => 150000,
    ]);

    // 1. Registrar la compra inicial de 6 unidades
    $this->actingAs($user)->post(route('compras.store'), [
        'proveedor_id' => $proveedor->id,
        'nro_factura_compra' => '001-001-0007788',
        'fecha_compra' => '2026-11-03',
        'condicion_compra' => 'contado',
        'items' => [
            [
                'producto_id' => $producto->id,
                'cantidad' => 6,
                'costo_unitario_compra' => 200000,
                'tasa_iva' => 10,
            ],
        ],
    ]);

    $compra = Compra::where('nro_factura_compra', '001-001-0007788')->firstOrFail();
    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(6.0);

    // 2. Anular la compra con motivo justificado
    $responseCancel = $this->actingAs($user)->post(route('compras.cancel', $compra), [
        'motivo' => 'Error en precio facturado por distribuidor y devolución acordada',
    ]);

    $responseCancel->assertRedirect(route('compras.show', $compra));
    $responseCancel->assertSessionHas('success');

    // 3. Verificar estado de la compra y auditoría
    $compra->refresh();
    expect($compra->estado)->toBe('anulada')
        ->and($compra->anulado_by)->toBe($user->id)
        ->and($compra->anulado_at)->not->toBeNull()
        ->and($compra->anulacion_motivo)->toBe('Error en precio facturado por distribuidor y devolución acordada');

    // 4. Verificar reversión estricta de stock físico en Producto
    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(0.0);

    // 5. Verificar registro inmutable de contra-asiento en Kardex (MovimientoStock)
    $this->assertDatabaseHas('movimientos_stock', [
        'tenant_id' => $tenant->id,
        'producto_id' => $producto->id,
        'tipo' => TipoMovimientoStock::AnulacionCompra->value,
        'cantidad' => 6,
        'stock_resultante' => 0,
        'costo_unitario_momento' => 200000,
        'origen_type' => Compra::class,
        'origen_id' => $compra->id,
        'created_by' => $user->id,
    ]);

    // 6. Verificar que la compra anulada se visualiza correctamente en show
    $responseShow = $this->actingAs($user)->get(route('compras.show', $compra));
    $responseShow->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Inventario/Compras/Show')
            ->where('compra.estado', 'anulada')
            ->where('compra.anulacion_motivo', 'Error en precio facturado por distribuidor y devolución acordada')
        );
});

test('cannot cancel purchase if current stock is insufficient because units were already sold or consumed', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id]);

    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'stock_actual' => 0,
        'costo_unitario_actual' => 100000,
    ]);

    // Registrar compra de 10 unidades
    $this->actingAs($user)->post(route('compras.store'), [
        'proveedor_id' => $proveedor->id,
        'nro_factura_compra' => '001-001-0005544',
        'fecha_compra' => '2026-11-03',
        'items' => [
            [
                'producto_id' => $producto->id,
                'cantidad' => 10,
                'costo_unitario_compra' => 120000,
            ],
        ],
    ]);

    $compra = Compra::where('nro_factura_compra', '001-001-0005544')->firstOrFail();

    // Simular que se vendieron 7 unidades, quedando solo 3 en stock
    $producto->stock_actual = 3;
    $producto->save();

    // Intentar anular la compra de 10 unidades
    $response = $this->actingAs($user)->post(route('compras.cancel', $compra), [
        'motivo' => 'Intento de anulación con stock insuficiente',
    ]);

    $response->assertSessionHas('error');
    $compra->refresh();
    $producto->refresh();

    // La compra debe permanecer registrada y el stock intacto en 3
    expect($compra->estado)->toBe('registrada')
        ->and((float) $producto->stock_actual)->toBe(3.0);

    // No debe existir movimiento de anulación en kardex
    $this->assertDatabaseMissing('movimientos_stock', [
        'tipo' => TipoMovimientoStock::AnulacionCompra->value,
        'origen_id' => $compra->id,
    ]);
});

test('cannot cancel an already cancelled purchase', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id]);
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'stock_actual' => 10,
    ]);

    $this->actingAs($user)->post(route('compras.store'), [
        'proveedor_id' => $proveedor->id,
        'nro_factura_compra' => '001-001-0003322',
        'fecha_compra' => '2026-11-03',
        'items' => [
            [
                'producto_id' => $producto->id,
                'cantidad' => 2,
                'costo_unitario_compra' => 100000,
            ],
        ],
    ]);

    $compra = Compra::where('nro_factura_compra', '001-001-0003322')->firstOrFail();

    // Primera anulación
    $this->actingAs($user)->post(route('compras.cancel', $compra), [
        'motivo' => 'Primera anulación válida',
    ])->assertRedirect(route('compras.show', $compra));

    // Segunda anulación repetida debe fallar
    $responseSecond = $this->actingAs($user)->post(route('compras.cancel', $compra), [
        'motivo' => 'Segunda anulación redundante',
    ]);

    $responseSecond->assertSessionHas('error');
});

test('cannot cancel purchase belonging to another tenant', function () {
    $tenantA = Tenant::factory()->create();
    $userA = User::factory()->create([
        'tenant_id' => $tenantA->id,
        'rol' => RolUsuario::Admin,
    ]);
    $proveedorA = Proveedor::factory()->create(['tenant_id' => $tenantA->id]);
    $productoA = Producto::factory()->create(['tenant_id' => $tenantA->id]);

    $tenantB = Tenant::factory()->create();
    $userB = User::factory()->create([
        'tenant_id' => $tenantB->id,
        'rol' => RolUsuario::Admin,
    ]);

    $compraA = Compra::factory()->create([
        'tenant_id' => $tenantA->id,
        'proveedor_id' => $proveedorA->id,
        'estado' => 'registrada',
    ]);

    $response = $this->actingAs($userB)->post(route('compras.cancel', $compraA), [
        'motivo' => 'Intento de anulación cross-tenant',
    ]);

    $response->assertNotFound();
});

test('read-only and salesman roles cannot cancel purchases', function () {
    $tenant = Tenant::factory()->create();
    $userLectura = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Lectura,
    ]);
    $userVendedor = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Vendedor,
    ]);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id]);

    $compra = Compra::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'estado' => 'registrada',
    ]);

    $this->actingAs($userLectura)
        ->post(route('compras.cancel', $compra), ['motivo' => 'Test lectura'])
        ->assertForbidden();

    $this->actingAs($userVendedor)
        ->post(route('compras.cancel', $compra), ['motivo' => 'Test vendedor'])
        ->assertForbidden();
});

test('motivo is required and must have minimum length to cancel a purchase', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id]);

    $compra = Compra::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'estado' => 'registrada',
    ]);

    $responseEmpty = $this->actingAs($user)->post(route('compras.cancel', $compra), [
        'motivo' => '',
    ]);
    $responseEmpty->assertSessionHasErrors('motivo');

    $responseShort = $this->actingAs($user)->post(route('compras.cancel', $compra), [
        'motivo' => 'ab',
    ]);
    $responseShort->assertSessionHasErrors('motivo');
});
