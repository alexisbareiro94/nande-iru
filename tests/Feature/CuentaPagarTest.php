<?php

use App\Actions\Caja\OpenCashSessionAction;
use App\Actions\Inventario\CancelStockPurchaseAction;
use App\Actions\Inventario\RecordStockPurchaseAction;
use App\Enums\RolUsuario;
use App\Models\Caja;
use App\Models\Compra;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing cuentas por pagar', function () {
    $this->get(route('cuentas-pagar.index'))->assertRedirect(route('login'));
});

test('users with role lectura cannot access cuentas por pagar', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Lectura,
    ]);

    $this->actingAs($user)->get(route('cuentas-pagar.index'))->assertForbidden();
});

test('authorized users can view cuentas por pagar index and statistics', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    $proveedor = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'razon_social' => 'Distribuidora Central S.A.',
        'saldo_pendiente_cache' => 5000000,
    ]);

    $compra = Compra::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'condicion_compra' => 'credito',
        'fecha_compra' => Carbon::now()->subDays(40),
        'fecha_vencimiento' => Carbon::now()->subDays(10),
        'total' => 5000000,
        'monto_pagado' => 0,
        'saldo_pendiente' => 5000000,
        'estado_pago' => 'pendiente',
    ]);

    $response = $this->actingAs($admin)->get(route('cuentas-pagar.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Proveedores/CuentasPagarIndex')
            ->has('proveedores.data', 1)
            ->where('stats.total_deuda_acumulada', 5000000)
            ->where('stats.facturas_vencidas_count', 1)
            ->where('stats.facturas_vencidas_monto', 5000000)
        );
});

test('authorized users can view provider debt statement and detail', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Cajero,
    ]);

    $proveedor = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'razon_social' => 'Cubiertas del Este S.R.L.',
        'saldo_pendiente_cache' => 3000000,
        'limite_credito' => 10000000,
    ]);

    $compra = Compra::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'condicion_compra' => 'credito',
        'fecha_compra' => Carbon::today(),
        'fecha_vencimiento' => Carbon::today()->addDays(30),
        'total' => 3000000,
        'monto_pagado' => 0,
        'saldo_pendiente' => 3000000,
        'estado_pago' => 'pendiente',
    ]);

    $response = $this->actingAs($cajero)->get(route('cuentas-pagar.show', $proveedor));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Proveedores/CuentaPagarShow')
            ->where('proveedor.id', $proveedor->id)
            ->has('comprasPendientes', 1)
            ->where('metrics.saldo_pendiente', 3000000)
            ->where('metrics.credito_disponible', 7000000)
        );
});

test('recording credit purchase increments supplier balance cache and sets due date', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $proveedor = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'dias_credito_habitual' => 45,
        'saldo_pendiente_cache' => 0,
    ]);

    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'costo_unitario_actual' => 100000,
    ]);

    $action = app(RecordStockPurchaseAction::class);
    $compra = $action->execute($tenant->id, $user->id, [
        'proveedor_id' => $proveedor->id,
        'nro_factura_compra' => '001-001-0005555',
        'fecha_compra' => '2026-11-01',
        'condicion_compra' => 'credito',
        'items' => [
            [
                'producto_id' => $producto->id,
                'cantidad' => 10,
                'costo_unitario_compra' => 200000,
                'tasa_iva' => 10,
            ],
        ],
    ]);

    expect((float) $compra->total)->toBe(2000000.0)
        ->and((float) $compra->saldo_pendiente)->toBe(2000000.0)
        ->and((float) $compra->monto_pagado)->toBe(0.0)
        ->and($compra->estado_pago)->toBe('pendiente')
        ->and(Carbon::parse($compra->fecha_vencimiento)->toDateString())->toBe('2026-12-16');

    $proveedor->refresh();
    expect((float) $proveedor->saldo_pendiente_cache)->toBe(2000000.0);
});

test('recording payment for a specific purchase updates purchase balance, payment status, and supplier cache', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $proveedor = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'saldo_pendiente_cache' => 4000000,
    ]);

    $compra = Compra::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'condicion_compra' => 'credito',
        'total' => 4000000,
        'monto_pagado' => 0,
        'saldo_pendiente' => 4000000,
        'estado_pago' => 'pendiente',
    ]);

    $response = $this->actingAs($admin)->post(route('cuentas-pagar.pagos.store', $proveedor), [
        'compra_id' => $compra->id,
        'monto' => 1500000,
        'fecha_pago' => '2026-11-06',
        'metodo_pago' => 'transferencia',
        'banco_origen' => 'Banco Itaú',
        'referencia' => 'TR-998877',
    ]);

    $response->assertRedirect();

    $compra->refresh();
    expect((float) $compra->monto_pagado)->toBe(1500000.0)
        ->and((float) $compra->saldo_pendiente)->toBe(2500000.0)
        ->and($compra->estado_pago)->toBe('parcial');

    $proveedor->refresh();
    expect((float) $proveedor->saldo_pendiente_cache)->toBe(2500000.0);

    $this->assertDatabaseHas('pagos_proveedores', [
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'compra_id' => $compra->id,
        'monto' => 1500000,
        'metodo_pago' => 'transferencia',
        'referencia' => 'TR-998877',
    ]);
});

test('recording payment with general FIFO distribution distributes funds across oldest credit purchases', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $proveedor = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'saldo_pendiente_cache' => 5000000,
    ]);

    $compra1 = Compra::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'condicion_compra' => 'credito',
        'fecha_compra' => '2026-10-01',
        'fecha_vencimiento' => '2026-10-31',
        'total' => 2000000,
        'monto_pagado' => 0,
        'saldo_pendiente' => 2000000,
        'estado_pago' => 'pendiente',
    ]);

    $compra2 = Compra::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'condicion_compra' => 'credito',
        'fecha_compra' => '2026-10-15',
        'fecha_vencimiento' => '2026-11-15',
        'total' => 3000000,
        'monto_pagado' => 0,
        'saldo_pendiente' => 3000000,
        'estado_pago' => 'pendiente',
    ]);

    // Pay 2,500,000 without specifying compra_id (FIFO)
    $response = $this->actingAs($admin)->post(route('cuentas-pagar.pagos.store', $proveedor), [
        'compra_id' => null,
        'monto' => 2500000,
        'fecha_pago' => '2026-11-06',
        'metodo_pago' => 'cheque',
        'referencia' => 'CHQ-12345',
    ]);

    $response->assertRedirect();

    $compra1->refresh();
    expect((float) $compra1->monto_pagado)->toBe(2000000.0)
        ->and((float) $compra1->saldo_pendiente)->toBe(0.0)
        ->and($compra1->estado_pago)->toBe('pagado');

    $compra2->refresh();
    expect((float) $compra2->monto_pagado)->toBe(500000.0)
        ->and((float) $compra2->saldo_pendiente)->toBe(2500000.0)
        ->and($compra2->estado_pago)->toBe('parcial');

    $proveedor->refresh();
    expect((float) $proveedor->saldo_pendiente_cache)->toBe(2500000.0);
});

test('recording cash payment with caja chica debits active cash session and registers cash movement', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $proveedor = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'saldo_pendiente_cache' => 1000000,
    ]);

    $compra = Compra::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'condicion_compra' => 'credito',
        'total' => 1000000,
        'monto_pagado' => 0,
        'saldo_pendiente' => 1000000,
        'estado_pago' => 'pendiente',
    ]);

    // Open cash session with 2,000,000 opening cash
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $openAction = app(OpenCashSessionAction::class);
    $sesion = $openAction->execute($tenant->id, $user->id, [
        'caja_id' => $caja->id,
        'monto_apertura_efectivo' => 2000000,
        'observaciones' => 'Apertura inicial',
    ]);

    $response = $this->actingAs($user)->post(route('cuentas-pagar.pagos.store', $proveedor), [
        'compra_id' => $compra->id,
        'monto' => 800000,
        'fecha_pago' => '2026-11-06',
        'metodo_pago' => 'efectivo',
        'pagar_con_caja' => true,
        'sesion_caja_id' => $sesion->id,
    ]);

    $response->assertRedirect();

    $this->assertDatabaseHas('movimientos_caja', [
        'tenant_id' => $tenant->id,
        'sesion_caja_id' => $sesion->id,
        'tipo' => 'egreso',
        'monto' => 800000,
    ]);

    $this->assertDatabaseHas('pagos_proveedores', [
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'sesion_caja_id' => $sesion->id,
        'monto' => 800000,
    ]);
});

test('cash payment fails if active cash session has insufficient cash', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $proveedor = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'saldo_pendiente_cache' => 1000000,
    ]);

    $compra = Compra::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'condicion_compra' => 'credito',
        'total' => 1000000,
        'monto_pagado' => 0,
        'saldo_pendiente' => 1000000,
        'estado_pago' => 'pendiente',
    ]);

    // Open cash session with only 100,000
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $openAction = app(OpenCashSessionAction::class);
    $sesion = $openAction->execute($tenant->id, $user->id, [
        'caja_id' => $caja->id,
        'monto_apertura_efectivo' => 100000,
        'observaciones' => 'Apertura inicial',
    ]);

    $response = $this->actingAs($user)->post(route('cuentas-pagar.pagos.store', $proveedor), [
        'compra_id' => $compra->id,
        'monto' => 500000,
        'fecha_pago' => '2026-11-06',
        'metodo_pago' => 'efectivo',
        'pagar_con_caja' => true,
        'sesion_caja_id' => $sesion->id,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error');

    // Supplier balance and purchase remain unchanged
    $proveedor->refresh();
    expect((float) $proveedor->saldo_pendiente_cache)->toBe(1000000.0);
});

test('cannot pay more than pending debt balance', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $proveedor = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'saldo_pendiente_cache' => 1000000,
    ]);

    $compra = Compra::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'condicion_compra' => 'credito',
        'total' => 1000000,
        'monto_pagado' => 0,
        'saldo_pendiente' => 1000000,
        'estado_pago' => 'pendiente',
    ]);

    $response = $this->actingAs($user)->post(route('cuentas-pagar.pagos.store', $proveedor), [
        'compra_id' => $compra->id,
        'monto' => 1500000, // exceeds 1,000,000
        'fecha_pago' => '2026-11-06',
        'metodo_pago' => 'transferencia',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('error');
});

test('cannot cancel purchase if payments have already been applied', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id, 'saldo_pendiente_cache' => 1000000]);

    $producto = Producto::factory()->create(['tenant_id' => $tenant->id, 'stock_actual' => 10]);

    $compra = Compra::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'condicion_compra' => 'credito',
        'total' => 1000000,
        'monto_pagado' => 200000, // already partially paid
        'saldo_pendiente' => 800000,
        'estado_pago' => 'parcial',
    ]);

    $action = app(CancelStockPurchaseAction::class);

    expect(fn () => $action->execute($tenant->id, $user->id, $compra, 'Error'))
        ->toThrow(DomainException::class, 'No es posible anular la factura de compra');
});

test('cancelling credit purchase without payments reverts supplier balance cache', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $proveedor = Proveedor::factory()->create(['tenant_id' => $tenant->id, 'saldo_pendiente_cache' => 1000000]);

    $producto = Producto::factory()->create(['tenant_id' => $tenant->id, 'stock_actual' => 10]);

    $compra = Compra::factory()->create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'condicion_compra' => 'credito',
        'total' => 1000000,
        'monto_pagado' => 0,
        'saldo_pendiente' => 1000000,
        'estado_pago' => 'pendiente',
        'estado' => 'confirmada',
    ]);

    $compra->items()->create([
        'tenant_id' => $tenant->id,
        'producto_id' => $producto->id,
        'cantidad' => 5,
        'costo_unitario_compra' => 200000,
        'tasa_iva' => 10,
        'monto_iva' => 18182,
        'subtotal' => 1000000,
    ]);

    $action = app(CancelStockPurchaseAction::class);
    $action->execute($tenant->id, $user->id, $compra, 'Factura con datos incorrectos');

    $compra->refresh();
    expect($compra->estado)->toBe('anulada')
        ->and((float) $compra->saldo_pendiente)->toBe(0.0);

    $proveedor->refresh();
    expect((float) $proveedor->saldo_pendiente_cache)->toBe(0.0);
});

test('tenant isolation prevents accessing cuentas por pagar of another tenant', function () {
    $tenant1 = Tenant::factory()->create();
    $tenant2 = Tenant::factory()->create();

    $user1 = User::factory()->create(['tenant_id' => $tenant1->id, 'rol' => RolUsuario::Admin]);
    $proveedorTenant2 = Proveedor::factory()->create(['tenant_id' => $tenant2->id]);

    $response = $this->actingAs($user1)->get(route('cuentas-pagar.show', $proveedorTenant2));

    // BelongsToTenant global scope restricts binding to user's tenant, returning 404
    $response->assertNotFound();
});
