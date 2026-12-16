<?php

use App\Enums\EstadoGastoOperativo;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Enums\RolUsuario;
use App\Enums\TasaIva;
use App\Models\Auditoria;
use App\Models\Caja;
use App\Models\CategoriaGasto;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\GastoOperativo;
use App\Models\MovimientoCaja;
use App\Models\Orden;
use App\Models\Producto;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ProfitReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('admin can move sale date and time backwards from cash movements, syncing cobro, orden, reports and audit', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Aceite Sintético 5W30',
        'stock_actual' => 10,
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
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 500000,
            ],
        ],
    ])->assertSessionHasNoErrors();

    $cobro = Cobro::where('tenant_id', $tenant->id)->firstOrFail();
    $orden = Orden::where('tenant_id', $tenant->id)->firstOrFail();
    $movimiento = MovimientoCaja::where('tenant_id', $tenant->id)
        ->where('origen_type', 'cobro')
        ->where('origen_id', $cobro->id)
        ->firstOrFail();

    $ayer = now()->subDay()->setTime(15, 45, 0);

    $this->actingAs($admin)
        ->patch(route('caja.movements.update-date', $movimiento->id), [
            'fecha_hora' => $ayer->format('Y-m-d H:i:s'),
            'motivo' => 'Venta olvidada de ayer al cierre',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $movimiento->refresh();
    $cobro->refresh();
    $orden->refresh();

    expect($movimiento->created_at->format('Y-m-d H:i'))->toBe($ayer->format('Y-m-d H:i'))
        ->and($cobro->fecha_cobro->format('Y-m-d H:i'))->toBe($ayer->format('Y-m-d H:i'))
        ->and($cobro->created_at->format('Y-m-d H:i'))->toBe($ayer->format('Y-m-d H:i'))
        ->and($orden->fecha_emision->format('Y-m-d H:i'))->toBe($ayer->format('Y-m-d H:i'));

    // Verificar reporte de ganancias: ahora suma ayer y no hoy
    /** @var ProfitReportService $reportService */
    $reportService = app(ProfitReportService::class);
    $reportAyer = $reportService->generateProfitReport($tenant->id, [
        'fecha_desde' => $ayer->toDateString(),
        'fecha_hasta' => $ayer->toDateString(),
    ]);
    $reportHoy = $reportService->generateProfitReport($tenant->id, [
        'fecha_desde' => now()->toDateString(),
        'fecha_hasta' => now()->toDateString(),
    ]);

    expect((float) $reportAyer['resumen']['ingresos_totales'])->toBe(500000.0)
        ->and((float) $reportHoy['resumen']['ingresos_totales'])->toBe(0.0);

    // Verificar auditoría registrada en MovimientoCaja, Cobro y Orden
    $auditMov = Auditoria::where('tenant_id', $tenant->id)
        ->where('auditable_type', MovimientoCaja::class)
        ->where('auditable_id', $movimiento->id)
        ->where('evento', 'actualizacion')
        ->first();

    expect($auditMov)->not->toBeNull()
        ->and($auditMov->user_id)->toBe($admin->id)
        ->and($auditMov->valores_nuevos['motivo'] ?? null)->toBe('Venta olvidada de ayer al cierre');
});

test('admin can edit movement date unlimited times as long as it is not in the future', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $admin->id,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $movimiento = MovimientoCaja::create([
        'tenant_id' => $tenant->id,
        'sesion_caja_id' => $sesion->id,
        'tipo' => 'ingreso',
        'categoria_movimiento' => 'ajuste_manual',
        'metodo_pago' => MetodoPago::Efectivo->value,
        'monto' => 50000,
        'concepto' => 'Ingreso manual de prueba',
        'origen_type' => 'manual',
        'origen_id' => null,
        'created_by' => $admin->id,
        'created_at' => now(),
    ]);

    $dosDiasAtras = now()->subDays(2)->setTime(10, 15, 0);
    $unDiaAtras = now()->subDay()->setTime(18, 30, 0);

    // Mover 2 días atrás
    $this->actingAs($admin)
        ->patch(route('caja.movements.update-date', $movimiento->id), [
            'fecha_hora' => $dosDiasAtras->format('Y-m-d H:i:s'),
        ])
        ->assertSessionHasNoErrors();

    // Volver a corregir a 1 día atrás (adelante respecto al cambio anterior, pero <= now())
    $this->actingAs($admin)
        ->patch(route('caja.movements.update-date', $movimiento->id), [
            'fecha_hora' => $unDiaAtras->format('Y-m-d H:i:s'),
        ])
        ->assertSessionHasNoErrors();

    $movimiento->refresh();
    expect($movimiento->created_at->format('Y-m-d H:i'))->toBe($unDiaAtras->format('Y-m-d H:i'));

    $auditsCount = Auditoria::where('tenant_id', $tenant->id)
        ->where('auditable_type', MovimientoCaja::class)
        ->where('auditable_id', $movimiento->id)
        ->count();

    expect($auditsCount)->toBe(2);
});

test('admin cannot set a future date or time on cash movement or sale', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $admin->id,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $movimiento = MovimientoCaja::create([
        'tenant_id' => $tenant->id,
        'sesion_caja_id' => $sesion->id,
        'tipo' => 'ingreso',
        'categoria_movimiento' => 'ajuste_manual',
        'metodo_pago' => MetodoPago::Efectivo->value,
        'monto' => 50000,
        'concepto' => 'Ingreso manual',
        'origen_type' => 'manual',
        'origen_id' => null,
        'created_by' => $admin->id,
        'created_at' => now(),
    ]);

    $manana = now()->addDay()->format('Y-m-d H:i:s');

    $this->actingAs($admin)
        ->patch(route('caja.movements.update-date', $movimiento->id), [
            'fecha_hora' => $manana,
        ])
        ->assertSessionHasErrors('fecha_hora');
});

test('admin can edit sale date from a closed cash session and via cobro endpoint', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $sesionCerrada = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $admin->id,
        'estado' => EstadoSesionCaja::Cerrada,
        'fecha_cierre' => now()->subHours(2),
    ]);

    $cobro = Cobro::factory()->create([
        'tenant_id' => $tenant->id,
        'sesion_caja_id' => $sesionCerrada->id,
        'cliente_id' => $cliente->id,
        'fecha_cobro' => now(),
        'created_by' => $admin->id,
    ]);

    $movimiento = MovimientoCaja::create([
        'tenant_id' => $tenant->id,
        'sesion_caja_id' => $sesionCerrada->id,
        'tipo' => 'ingreso',
        'categoria_movimiento' => 'cobro_orden',
        'metodo_pago' => MetodoPago::Efectivo->value,
        'monto' => $cobro->monto_total_cobrado,
        'concepto' => "Cobro {$cobro->numero_recibo}",
        'origen_type' => 'cobro',
        'origen_id' => $cobro->id,
        'created_by' => $admin->id,
        'created_at' => now(),
    ]);

    $tresDiasAtras = now()->subDays(3)->setTime(11, 20, 0);

    $this->actingAs($admin)
        ->patch(route('caja.sales.update-date', $cobro->id), [
            'fecha_hora' => $tresDiasAtras->format('Y-m-d H:i:s'),
        ])
        ->assertSessionHasNoErrors();

    $cobro->refresh();
    $movimiento->refresh();

    expect($cobro->fecha_cobro->format('Y-m-d H:i'))->toBe($tresDiasAtras->format('Y-m-d H:i'))
        ->and($movimiento->created_at->format('Y-m-d H:i'))->toBe($tresDiasAtras->format('Y-m-d H:i'));
});

test('admin updating gasto operativo cash movement syncs fecha_gasto', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $admin->id,
        'estado' => EstadoSesionCaja::Abierta,
    ]);
    $categoria = CategoriaGasto::factory()->create(['tenant_id' => $tenant->id]);

    $gasto = GastoOperativo::create([
        'tenant_id' => $tenant->id,
        'categoria_gasto_id' => $categoria->id,
        'sesion_caja_id' => $sesion->id,
        'fecha_gasto' => now()->toDateString(),
        'descripcion' => 'Compra de insumos varios',
        'tasa_iva' => TasaIva::Exenta,
        'monto_total' => 80000,
        'monto_iva_credito' => 0,
        'monto_neto_sin_iva' => 80000,
        'metodo_pago' => MetodoPago::Efectivo,
        'estado' => EstadoGastoOperativo::Registrado,
        'created_by' => $admin->id,
    ]);

    $movimiento = MovimientoCaja::create([
        'tenant_id' => $tenant->id,
        'sesion_caja_id' => $sesion->id,
        'tipo' => 'egreso',
        'categoria_movimiento' => 'gasto_menor',
        'metodo_pago' => MetodoPago::Efectivo->value,
        'monto' => 80000,
        'concepto' => 'Gasto: Compra de insumos varios',
        'origen_type' => 'gasto_operativo',
        'origen_id' => $gasto->id,
        'created_by' => $admin->id,
        'created_at' => now(),
    ]);

    $ayer = now()->subDay()->setTime(9, 10, 0);

    $this->actingAs($admin)
        ->patch(route('caja.movements.update-date', $movimiento->id), [
            'fecha_hora' => $ayer->format('Y-m-d H:i:s'),
        ])
        ->assertSessionHasNoErrors();

    $gasto->refresh();
    $movimiento->refresh();

    expect($gasto->fecha_gasto->toDateString())->toBe($ayer->toDateString())
        ->and($movimiento->created_at->format('Y-m-d H:i'))->toBe($ayer->format('Y-m-d H:i'));
});

test('non-admin roles and cross-tenant admins cannot edit movement dates', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $cajero = User::factory()->create(['tenant_id' => $tenantA->id, 'rol' => RolUsuario::Cajero]);
    $vendedor = User::factory()->create(['tenant_id' => $tenantA->id, 'rol' => RolUsuario::Vendedor]);
    $adminB = User::factory()->create(['tenant_id' => $tenantB->id, 'rol' => RolUsuario::Admin]);

    $caja = Caja::factory()->create(['tenant_id' => $tenantA->id]);
    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenantA->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $cajero->id,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $movimiento = MovimientoCaja::create([
        'tenant_id' => $tenantA->id,
        'sesion_caja_id' => $sesion->id,
        'tipo' => 'ingreso',
        'categoria_movimiento' => 'ajuste_manual',
        'metodo_pago' => MetodoPago::Efectivo->value,
        'monto' => 10000,
        'concepto' => 'Ingreso',
        'origen_type' => 'manual',
        'origen_id' => null,
        'created_by' => $cajero->id,
        'created_at' => now(),
    ]);

    $ayer = now()->subDay()->format('Y-m-d H:i:s');

    $this->actingAs($cajero)
        ->patch(route('caja.movements.update-date', $movimiento->id), ['fecha_hora' => $ayer])
        ->assertForbidden();

    $this->actingAs($vendedor)
        ->patch(route('caja.movements.update-date', $movimiento->id), ['fecha_hora' => $ayer])
        ->assertForbidden();

    $this->actingAs($adminB)
        ->patch(route('caja.movements.update-date', $movimiento->id), ['fecha_hora' => $ayer])
        ->assertNotFound();
});

test('caja index includes sold items in cash movement cobro_referencia even when cash session is closed', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Filtro de Aire Premium',
        'stock_actual' => 5,
        'precio_venta_sugerido' => 120000,
        'costo_unitario_actual' => 70000,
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

    $this->actingAs($admin)->post(route('caja.quick-service'), [
        'cliente_id' => $cliente->id,
        'sesion_caja_id' => $sesion->id,
        'items' => [
            [
                'tipo_item' => 'producto',
                'producto_id' => $producto->id,
                'cantidad' => 1,
                'precio_unitario_con_iva' => 120000,
            ],
        ],
        'metodos_pago' => [
            [
                'metodo_pago' => 'efectivo',
                'monto' => 120000,
            ],
        ],
    ])->assertSessionHasNoErrors();

    // Cerrar la caja para verificar que el admin aún puede ver los movimientos históricos y qué se vendió
    $sesion->update([
        'estado' => EstadoSesionCaja::Cerrada,
        'fecha_cierre' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('caja.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Caja/Index')
            ->has('movimientosRecientes', 1)
            ->where('movimientosRecientes.0.cobro_referencia.items.0.descripcion', 'Filtro de Aire Premium')
            ->where('movimientosRecientes.0.cobro_referencia.items.0.cantidad', 1)
        );
});
