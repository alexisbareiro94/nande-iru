<?php

use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Enums\RolUsuario;
use App\Enums\TasaIva;
use App\Enums\TipoMovimientoStock;
use App\Models\Auditoria;
use App\Models\Caja;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\CobroImputacion;
use App\Models\CobroMetodo;
use App\Models\Factura;
use App\Models\FacturaItem;
use App\Models\FacturaOrden;
use App\Models\MovimientoCaja;
use App\Models\MovimientoStock;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\Producto;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('cashier can cancel a paid product sale with cash refund referencing the sale and restoring stock', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Cajero,
    ]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubierta 205/55 R16',
        'stock_actual' => 10,
        'precio_venta_sugerido' => 450000,
        'costo_unitario_actual' => 300000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $cajero->id,
        'monto_apertura_efectivo' => 200000,
        'saldo_esperado_efectivo' => 200000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    // Registrar venta al paso con 2 unidades en efectivo (900.000 Gs.)
    $this->actingAs($cajero)->post(route('caja.quick-service'), [
        'cliente_id' => $cliente->id,
        'sesion_caja_id' => $sesion->id,
        'items' => [
            [
                'tipo_item' => 'producto',
                'producto_id' => $producto->id,
                'cantidad' => 2,
                'precio_unitario_con_iva' => 450000,
            ],
        ],
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 900000,
            ],
        ],
    ])->assertSessionHasNoErrors();

    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(8.0);

    $cobro = Cobro::where('tenant_id', $tenant->id)->firstOrFail();
    $orden = Orden::where('tenant_id', $tenant->id)->firstOrFail();

    $sesion->refresh();
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(1100000.0);

    // Anular la venta devolviendo en efectivo
    $response = $this->actingAs($cajero)->post(route('caja.sales.cancel', $cobro->id), [
        'sesion_caja_id' => $sesion->id,
        'metodo_devolucion' => 'efectivo',
        'motivo' => 'Cliente desistió de la compra por error en medida',
        'devolver_stock' => true,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('caja.index'));

    // Verificar cobro anulado con trazabilidad
    $cobro->refresh();
    expect($cobro->estado)->toBe('anulado');
    expect($cobro->metodo_devolucion)->toBe(MetodoPago::Efectivo);
    expect($cobro->anulacion_motivo)->toBe('Cliente desistió de la compra por error en medida');
    expect($cobro->anulado_by)->toBe($cajero->id);
    expect($cobro->anulado_at)->not->toBeNull();

    // Verificar orden anulada
    $orden->refresh();
    expect($orden->estado_operativo)->toBe(EstadoOperativoOrden::Anulada);
    expect($orden->estado_pago)->toBe(EstadoPagoOrden::Anulado);
    expect((float) $orden->monto_pagado)->toBe(0.0);
    expect((float) $orden->saldo_pendiente)->toBe(0.0);

    // Verificar movimiento de salida en caja referenciando a la venta
    $movDevolucion = MovimientoCaja::where('tenant_id', $tenant->id)
        ->where('sesion_caja_id', $sesion->id)
        ->where('tipo', 'egreso')
        ->where('categoria_movimiento', 'devolucion_venta')
        ->first();

    expect($movDevolucion)->not->toBeNull();
    expect($movDevolucion->metodo_pago)->toBe(MetodoPago::Efectivo);
    expect((float) $movDevolucion->monto)->toBe(900000.0);
    expect($movDevolucion->origen_type)->toBe('cobro');
    expect((int) $movDevolucion->origen_id)->toBe($cobro->id);
    expect($movDevolucion->concepto)->toContain($cobro->numero_recibo);
    expect($movDevolucion->concepto)->toContain($orden->numero_orden);

    // Verificar caja: sumó egreso efectivo y devolvió saldo esperado a 200.000
    $sesion->refresh();
    expect((float) $sesion->total_egresos_efectivo)->toBe(900000.0);
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(200000.0);

    // Verificar reingreso de stock en producto y Kardex
    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(10.0);

    $kardexReverso = MovimientoStock::where('tenant_id', $tenant->id)
        ->where('producto_id', $producto->id)
        ->where('tipo', TipoMovimientoStock::AnulacionVenta)
        ->first();
    expect($kardexReverso)->not->toBeNull();
    expect((float) $kardexReverso->cantidad)->toBe(2.0);
    expect((float) $kardexReverso->stock_resultante)->toBe(10.0);
});

test('cashier can cancel a sale with bank transfer refund without reducing physical drawer cash', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Cajero,
    ]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'stock_actual' => 6,
        'precio_venta_sugerido' => 500000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $cajero->id,
        'monto_apertura_efectivo' => 100000,
        'saldo_esperado_efectivo' => 100000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $this->actingAs($cajero)->post(route('caja.quick-service'), [
        'cliente_id' => $cliente->id,
        'sesion_caja_id' => $sesion->id,
        'items' => [
            [
                'tipo_item' => 'producto',
                'producto_id' => $producto->id,
                'cantidad' => 1,
                'precio_unitario_con_iva' => 500000,
            ],
        ],
        'tipo_facturacion' => 'facturar_ahora',
        'factura_timbrado' => '12548900',
        'factura_establecimiento' => '001',
        'factura_punto_expedicion' => '001',
        'factura_numero' => '0000777',
        'factura_razon_social' => $cliente->nombre_razon_social,
        'factura_ruc_ci' => $cliente->ruc_ci ?: '44444401-7',
        'metodos_pago' => [
            [
                'metodo_pago' => 'transferencia',
                'monto' => 500000,
                'referencia_comprobante' => 'SIPAP-IN-111',
            ],
        ],
    ])->assertSessionHasNoErrors();

    $cobro = Cobro::where('tenant_id', $tenant->id)->firstOrFail();
    $factura = Factura::where('tenant_id', $tenant->id)->firstOrFail();
    expect($factura->estado)->toBe('emitida');

    // Gaveta física sigue teniendo 100.000 Gs., pero total_ingresos_otros tiene 500.000 Gs.
    $sesion->refresh();
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(100000.0);
    expect((float) $sesion->total_ingresos_otros)->toBe(500000.0);

    // Anular con devolución por transferencia (debe funcionar aunque en gaveta haya solo 100.000 Gs.)
    $response = $this->actingAs($cajero)->post(route('caja.sales.cancel', $cobro->id), [
        'sesion_caja_id' => $sesion->id,
        'metodo_devolucion' => 'transferencia',
        'referencia_devolucion' => 'SIPAP-DEV-9988',
        'motivo' => 'Devolución vía transferencia a pedido del cliente',
        'devolver_stock' => true,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('caja.index'));

    $cobro->refresh();
    expect($cobro->estado)->toBe('anulado');
    expect($cobro->metodo_devolucion)->toBe(MetodoPago::Transferencia);
    expect($cobro->referencia_devolucion)->toBe('SIPAP-DEV-9988');

    // Factura exclusiva también anulada
    $factura->refresh();
    expect($factura->estado)->toBe('anulada');

    // Saldo físico de gaveta intacto (100.000), egresos_otros = 500.000
    $sesion->refresh();
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(100000.0);
    expect((float) $sesion->total_egresos_efectivo)->toBe(0.0);
    expect((float) $sesion->total_egresos_otros)->toBe(500000.0);

    $movDevolucion = MovimientoCaja::where('tenant_id', $tenant->id)
        ->where('categoria_movimiento', 'devolucion_venta')
        ->first();
    expect($movDevolucion)->not->toBeNull();
    expect($movDevolucion->metodo_pago)->toBe(MetodoPago::Transferencia);
    expect($movDevolucion->concepto)->toContain('SIPAP-DEV-9988');

    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(6.0);
});

test('cannot cancel a sale in cash when drawer balance is insufficient', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $admin->id,
        'monto_apertura_efectivo' => 50000,
        'saldo_esperado_efectivo' => 50000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'total_general' => 300000,
        'monto_pagado' => 300000,
        'saldo_pendiente' => 0,
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
    ]);

    $cobro = Cobro::create([
        'tenant_id' => $tenant->id,
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'numero_recibo' => 'REC-202612-0001',
        'fecha_cobro' => now(),
        'monto_total_cobrado' => 300000,
        'estado' => 'confirmado',
        'created_by' => $admin->id,
    ]);

    CobroImputacion::create([
        'tenant_id' => $tenant->id,
        'cobro_id' => $cobro->id,
        'orden_id' => $orden->id,
        'monto_imputado' => 300000,
        'created_at' => now(),
    ]);

    $response = $this->actingAs($admin)->post(route('caja.sales.cancel', $cobro->id), [
        'sesion_caja_id' => $sesion->id,
        'metodo_devolucion' => 'efectivo',
        'motivo' => 'Intento sin saldo suficiente en gaveta',
    ]);

    $response->assertSessionHas('error');
    $cobro->refresh();
    expect($cobro->estado)->toBe('confirmado');
    expect(MovimientoCaja::where('categoria_movimiento', 'devolucion_venta')->count())->toBe(0);
});

test('only admin can delete a sale without trace and non-admin roles receive 403', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $cajero = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Cajero]);
    $jefe = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::JefeTaller]);
    $vendedor = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Vendedor]);
    $lectura = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Lectura]);

    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $cajero->id,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $cobro = Cobro::create([
        'tenant_id' => $tenant->id,
        'sesion_caja_id' => $sesion->id,
        'cliente_id' => $cliente->id,
        'numero_recibo' => 'REC-202612-0010',
        'fecha_cobro' => now(),
        'monto_total_cobrado' => 100000,
        'estado' => 'confirmado',
        'created_by' => $cajero->id,
    ]);

    foreach ([$cajero, $jefe, $vendedor, $lectura] as $nonAdmin) {
        $this->actingAs($nonAdmin)
            ->delete(route('caja.sales.destroy-without-trace', $cobro->id))
            ->assertForbidden();
    }

    // Admin de otro tenant también queda bloqueado por aislamiento multi-tenant (404/403)
    $otherTenant = Tenant::factory()->create();
    $otherAdmin = User::factory()->create(['tenant_id' => $otherTenant->id, 'rol' => RolUsuario::Admin]);
    $otherTenantResponse = $this->actingAs($otherAdmin)
        ->delete(route('caja.sales.destroy-without-trace', $cobro->id));
    expect(in_array($otherTenantResponse->status(), [403, 404], true))->toBeTrue();

    expect(Cobro::withoutGlobalScopes()->find($cobro->id))->not->toBeNull();
});

test('admin can delete a confirmed sale completely without leaving any trace in cash, stock or audit logs', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'stock_actual' => 15,
        'precio_venta_sugerido' => 250000,
        'costo_unitario_actual' => 150000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $admin->id,
        'monto_apertura_efectivo' => 100000,
        'saldo_esperado_efectivo' => 100000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    // Registrar venta mixta (300.000 efectivo + 200.000 transferencia) con factura
    $this->actingAs($admin)->post(route('caja.quick-service'), [
        'cliente_id' => $cliente->id,
        'sesion_caja_id' => $sesion->id,
        'items' => [
            [
                'tipo_item' => 'producto',
                'producto_id' => $producto->id,
                'cantidad' => 2,
                'precio_unitario_con_iva' => 250000,
            ],
        ],
        'tipo_facturacion' => 'facturar_ahora',
        'factura_timbrado' => '12548900',
        'factura_establecimiento' => '001',
        'factura_punto_expedicion' => '001',
        'factura_numero' => '0000501',
        'factura_razon_social' => $cliente->nombre_razon_social,
        'factura_ruc_ci' => $cliente->ruc_ci ?: '44444401-7',
        'metodos_pago' => [
            ['metodo_pago' => 'efectivo', 'monto' => 300000],
            ['metodo_pago' => 'transferencia', 'monto' => 200000, 'referencia_comprobante' => 'TR-501'],
        ],
    ])->assertSessionHasNoErrors();

    $cobro = Cobro::where('tenant_id', $tenant->id)->firstOrFail();
    $orden = Orden::where('tenant_id', $tenant->id)->firstOrFail();
    $factura = Factura::where('tenant_id', $tenant->id)->firstOrFail();
    $cobroId = $cobro->id;
    $ordenId = $orden->id;
    $facturaId = $factura->id;

    // Verificar que existían auditorías y movimientos antes de borrar
    expect(Auditoria::where('auditable_type', Cobro::class)->where('auditable_id', $cobroId)->count())->toBeGreaterThan(0);
    expect(Auditoria::where('auditable_type', Orden::class)->where('auditable_id', $ordenId)->count())->toBeGreaterThan(0);
    expect(Auditoria::where('auditable_type', Factura::class)->where('auditable_id', $facturaId)->count())->toBeGreaterThan(0);

    $sesion->refresh();
    expect((float) $sesion->total_ingresos_efectivo)->toBe(300000.0);
    expect((float) $sesion->total_ingresos_otros)->toBe(200000.0);
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(400000.0);

    // Borrar sin rastro
    $response = $this->actingAs($admin)->delete(route('caja.sales.destroy-without-trace', $cobroId));
    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('caja.index'));

    // Cero registros de la venta en toda la BD
    expect(Cobro::where('id', $cobroId)->exists())->toBeFalse();
    expect(CobroMetodo::where('cobro_id', $cobroId)->exists())->toBeFalse();
    expect(CobroImputacion::where('cobro_id', $cobroId)->exists())->toBeFalse();
    expect(Orden::where('id', $ordenId)->exists())->toBeFalse();
    expect(OrdenItem::where('orden_id', $ordenId)->exists())->toBeFalse();
    expect(Factura::where('id', $facturaId)->exists())->toBeFalse();
    expect(FacturaItem::where('factura_id', $facturaId)->exists())->toBeFalse();
    expect(FacturaOrden::where('factura_id', $facturaId)->exists())->toBeFalse();
    expect(MovimientoCaja::where('tenant_id', $tenant->id)->where('origen_id', $cobroId)->exists())->toBeFalse();
    expect(MovimientoCaja::where('tenant_id', $tenant->id)->where('categoria_movimiento', 'devolucion_venta')->exists())->toBeFalse();
    expect(MovimientoStock::where('tenant_id', $tenant->id)->where('origen_id', $ordenId)->exists())->toBeFalse();

    // Cero rastros en auditoría
    expect(Auditoria::where('tenant_id', $tenant->id)->where('auditable_type', Cobro::class)->where('auditable_id', $cobroId)->count())->toBe(0);
    expect(Auditoria::where('tenant_id', $tenant->id)->where('auditable_type', Orden::class)->where('auditable_id', $ordenId)->count())->toBe(0);
    expect(Auditoria::where('tenant_id', $tenant->id)->where('auditable_type', Factura::class)->where('auditable_id', $facturaId)->count())->toBe(0);

    // Stock restaurado exactamente a 15
    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(15.0);

    // Sesión de caja restaurada a su estado previo exacto (100.000 efectivo apertura, 0 ingresos)
    $sesion->refresh();
    expect((float) $sesion->total_ingresos_efectivo)->toBe(0.0);
    expect((float) $sesion->total_ingresos_otros)->toBe(0.0);
    expect((float) $sesion->total_egresos_efectivo)->toBe(0.0);
    expect((float) $sesion->saldo_esperado_efectivo)->toBe(100000.0);
});

test('admin can delete without trace a sale that was previously cancelled and refunded in a later session', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'stock_actual' => 10,
        'precio_venta_sugerido' => 200000,
        'tasa_iva' => TasaIva::Iva10,
    ]);

    // Sesión 1: se vende el producto por 200.000 en efectivo y luego se cierra la caja
    $sesion1 = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $admin->id,
        'monto_apertura_efectivo' => 100000,
        'saldo_esperado_efectivo' => 100000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $this->actingAs($admin)->post(route('caja.quick-service'), [
        'cliente_id' => $cliente->id,
        'sesion_caja_id' => $sesion1->id,
        'items' => [
            [
                'tipo_item' => 'producto',
                'producto_id' => $producto->id,
                'cantidad' => 1,
                'precio_unitario_con_iva' => 200000,
            ],
        ],
        'metodos_pago' => [
            ['metodo_pago' => 'efectivo', 'monto' => 200000],
        ],
    ])->assertSessionHasNoErrors();

    $cobro = Cobro::where('tenant_id', $tenant->id)->firstOrFail();
    $orden = Orden::where('tenant_id', $tenant->id)->firstOrFail();

    // Cerrar Sesión 1 con 300.000 declarados (exacto)
    $this->actingAs($admin)->post(route('caja.close', $sesion1->id), [
        'saldo_declarado_cierre' => 300000,
    ])->assertSessionHasNoErrors();

    // Sesión 2: al día siguiente se anula la venta con devolución en efectivo
    $sesion2 = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $admin->id,
        'monto_apertura_efectivo' => 500000,
        'saldo_esperado_efectivo' => 500000,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $this->actingAs($admin)->post(route('caja.sales.cancel', $cobro->id), [
        'sesion_caja_id' => $sesion2->id,
        'metodo_devolucion' => 'efectivo',
        'motivo' => 'Anulación al día siguiente',
        'devolver_stock' => true,
    ])->assertSessionHasNoErrors();

    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(10.0);

    $sesion2->refresh();
    expect((float) $sesion2->total_egresos_efectivo)->toBe(200000.0);
    expect((float) $sesion2->saldo_esperado_efectivo)->toBe(300000.0);

    // Ahora el admin decide borrar esa venta anulada sin dejar ningún rastro
    $this->actingAs($admin)
        ->delete(route('caja.sales.destroy-without-trace', $cobro->id))
        ->assertSessionHasNoErrors();

    // Stock sigue exactamente en 10 (no se sumó ni restó de más)
    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(10.0);

    // Sesión 1 (cerrada) queda sin ese ingreso y con diferencia recalculada
    $sesion1->refresh();
    expect((float) $sesion1->total_ingresos_efectivo)->toBe(0.0);
    expect((float) $sesion1->saldo_esperado_efectivo)->toBe(100000.0);

    // Sesión 2 (abierta) queda sin ese egreso de devolución
    $sesion2->refresh();
    expect((float) $sesion2->total_egresos_efectivo)->toBe(0.0);
    expect((float) $sesion2->saldo_esperado_efectivo)->toBe(500000.0);

    // Cero registros en BD y auditorías
    expect(Cobro::where('id', $cobro->id)->exists())->toBeFalse();
    expect(Orden::where('id', $orden->id)->exists())->toBeFalse();
    expect(MovimientoCaja::where('tenant_id', $tenant->id)->where('origen_id', $cobro->id)->exists())->toBeFalse();
    expect(Auditoria::where('tenant_id', $tenant->id)->where('auditable_type', Cobro::class)->where('auditable_id', $cobro->id)->count())->toBe(0);
    expect(Auditoria::where('tenant_id', $tenant->id)->where('auditable_type', Orden::class)->where('auditable_id', $orden->id)->count())->toBe(0);
});
