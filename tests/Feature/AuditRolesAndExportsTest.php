<?php

use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\OrigenOrden;
use App\Enums\RolUsuario;
use App\Enums\TasaIva;
use App\Models\Auditoria;
use App\Models\Cliente;
use App\Models\Factura;
use App\Models\Orden;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

test('milestone: cancelling an order records an audit log with user, ip, cancellation reason, and timestamp', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OT-AUDIT-001',
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => OrigenOrden::Taller,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::EnProceso,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'created_by' => $admin->id,
    ]);

    $motivoAnulacion = 'Cliente desistió del trabajo por presupuesto elevado y falta de tiempo';

    $response = $this->actingAs($admin)
        ->withServerVariables(['REMOTE_ADDR' => '192.168.1.150', 'HTTP_USER_AGENT' => 'ÑandeIrũTestBrowser/1.0'])
        ->post(route('taller.cancel', $orden->id), [
            'motivo' => $motivoAnulacion,
        ]);

    $response->assertRedirect(route('taller.show', $orden->id));
    $response->assertSessionHas('success');

    $orden->refresh();
    expect($orden->estado_operativo)->toBe(EstadoOperativoOrden::Anulada)
        ->and($orden->anulacion_motivo)->toBe($motivoAnulacion)
        ->and($orden->anulado_by)->toBe($admin->id)
        ->and($orden->anulado_at)->not->toBeNull();

    // Verificación rigurosa en tabla inmutable de auditorías
    $auditLog = Auditoria::where('tenant_id', $tenant->id)
        ->where('auditable_type', Orden::class)
        ->where('auditable_id', $orden->id)
        ->where('evento', 'anulacion')
        ->first();

    expect($auditLog)->not->toBeNull()
        ->and($auditLog->user_id)->toBe($admin->id)
        ->and($auditLog->ip_address)->toBe('192.168.1.150')
        ->and($auditLog->user_agent)->toContain('ÑandeIrũTestBrowser')
        ->and($auditLog->created_at)->not->toBeNull()
        ->and($auditLog->created_at->diffInSeconds(now()))->toBeLessThan(5);

    expect($auditLog->valores_nuevos)->toBeArray()
        ->and($auditLog->valores_nuevos['anulacion_motivo'])->toBe($motivoAnulacion)
        ->and($auditLog->valores_nuevos['estado_operativo'])->toBe('anulada');

    expect($auditLog->valores_anteriores)->toBeArray()
        ->and($auditLog->valores_anteriores['estado_operativo'])->toBe('en_proceso');
});

test('audit log viewer displays entries and allows filtering by event, entity, and date', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    // Crear entradas de prueba
    Auditoria::create([
        'tenant_id' => $tenant->id,
        'user_id' => $admin->id,
        'evento' => 'creacion',
        'auditable_type' => 'App\Models\Producto',
        'auditable_id' => 10,
        'valores_anteriores' => null,
        'valores_nuevos' => ['nombre' => 'Cubierta 175/70 R13'],
        'ip_address' => '10.0.0.1',
        'user_agent' => 'System',
        'created_at' => now()->subDays(2),
    ]);

    Auditoria::create([
        'tenant_id' => $tenant->id,
        'user_id' => $admin->id,
        'evento' => 'anulacion',
        'auditable_type' => 'App\Models\Orden',
        'auditable_id' => 25,
        'valores_anteriores' => ['estado' => 'abierta'],
        'valores_nuevos' => ['estado' => 'anulada', 'anulacion_motivo' => 'Error en número de chapa'],
        'ip_address' => '10.0.0.2',
        'user_agent' => 'System',
        'created_at' => now(),
    ]);

    // Otro tenant aislado
    $tenantB = Tenant::factory()->create();
    Auditoria::create([
        'tenant_id' => $tenantB->id,
        'user_id' => null,
        'evento' => 'anulacion',
        'auditable_type' => 'App\Models\Orden',
        'auditable_id' => 999,
        'valores_anteriores' => null,
        'valores_nuevos' => ['motivo' => 'Tenant B anulación'],
        'ip_address' => '10.0.0.99',
        'user_agent' => 'System',
        'created_at' => now(),
    ]);

    // 1. Acceso general admin
    $response = $this->actingAs($admin)->get(route('auditorias.index'));
    $response->assertOk();
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Auditoria/Index')
        ->has('auditorias.data', 2)
        ->where('auditorias.data.0.auditable_id', 25)
        ->has('usuarios')
        ->has('eventos')
        ->has('modelos')
    );

    // 2. Filtro por evento = 'anulacion'
    $responseAnulaciones = $this->actingAs($admin)->get(route('auditorias.index', ['evento' => 'anulacion']));
    $responseAnulaciones->assertOk();
    $responseAnulaciones->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Auditoria/Index')
        ->has('auditorias.data', 1)
        ->where('auditorias.data.0.evento', 'anulacion')
        ->where('auditorias.data.0.auditable_id', 25)
    );

    // 3. Filtro por auditable_type = 'Producto'
    $responseProductos = $this->actingAs($admin)->get(route('auditorias.index', ['auditable_type' => 'Producto']));
    $responseProductos->assertOk();
    $responseProductos->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Auditoria/Index')
        ->has('auditorias.data', 1)
        ->where('auditorias.data.0.evento', 'creacion')
        ->where('auditorias.data.0.auditable_id', 10)
    );
});

test('role permissions: cashier can operate cash and invoicing but is forbidden from workshop modifications, reports, audit, and payroll', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Cajero,
    ]);

    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);
    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OT-CAJERO-01',
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => OrigenOrden::Taller,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::EnProceso,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'created_by' => $cajero->id,
    ]);

    // 1. Acceso permitido a su área: Caja, Facturas y Cuentas Corrientes
    $this->actingAs($cajero)->get(route('caja.index'))->assertOk();
    $this->actingAs($cajero)->get(route('facturas.index'))->assertOk();
    $this->actingAs($cajero)->get(route('cuentas-corrientes.index'))->assertOk();

    // 2. Acceso restringido (403): Reportes, Auditoría y Liquidaciones
    $this->actingAs($cajero)->get(route('reportes.index'))->assertForbidden();
    $this->actingAs($cajero)->get(route('reportes.utilidad'))->assertForbidden();
    $this->actingAs($cajero)->get(route('auditorias.index'))->assertForbidden();
    $this->actingAs($cajero)->get(route('liquidaciones.index'))->assertForbidden();

    // 3. Restricción en taller: Cajero no puede modificar ítems ni anular órdenes de taller
    $this->actingAs($cajero)->post(route('taller.items.store', $orden->id), [
        'tipo_item' => 'servicio',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 50000,
    ])->assertForbidden();

    $this->actingAs($cajero)->post(route('taller.cancel', $orden->id), [
        'motivo' => 'Cajero intentando anular',
    ])->assertForbidden();
});

test('role permissions: jefe_taller can operate workshop but is forbidden from cash sessions, invoicing, reports, audit, and payroll', function () {
    $tenant = Tenant::factory()->create();
    $jefeTaller = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::JefeTaller,
    ]);

    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'costo_unitario_actual' => 100000,
        'precio_venta_sugerido' => 180000,
        'tasa_iva' => TasaIva::Iva10,
        'stock_actual' => 20,
    ]);

    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OT-JEFE-01',
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => OrigenOrden::Taller,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::EnProceso,
        'estado_pago' => EstadoPagoOrden::Pendiente,
        'created_by' => $jefeTaller->id,
    ]);

    // 1. Acceso permitido a su área: Taller y gestión operativa
    $this->actingAs($jefeTaller)->get(route('taller.index'))->assertOk();
    $this->actingAs($jefeTaller)->get(route('taller.show', $orden->id))->assertOk();

    // Agregar ítem en taller es permitido para jefe_taller
    $this->actingAs($jefeTaller)->post(route('taller.items.store', $orden->id), [
        'tipo_item' => 'producto',
        'producto_id' => $producto->id,
        'cantidad' => 2,
        'precio_unitario_con_iva' => 180000,
    ])->assertRedirect(route('taller.show', $orden->id));

    // 2. Acceso restringido (403): Caja, Facturas, Reportes, Auditoría y Liquidaciones
    $this->actingAs($jefeTaller)->get(route('caja.index'))->assertForbidden();
    $this->actingAs($jefeTaller)->get(route('facturas.index'))->assertForbidden();
    $this->actingAs($jefeTaller)->get(route('cuentas-corrientes.index'))->assertForbidden();
    $this->actingAs($jefeTaller)->get(route('reportes.index'))->assertForbidden();
    $this->actingAs($jefeTaller)->get(route('auditorias.index'))->assertForbidden();
    $this->actingAs($jefeTaller)->get(route('liquidaciones.index'))->assertForbidden();
});

test('role permissions: admin has unrestricted universal access to all modules', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    $this->actingAs($admin)->get(route('reportes.index'))->assertOk();
    $this->actingAs($admin)->get(route('auditorias.index'))->assertOk();
    $this->actingAs($admin)->get(route('caja.index'))->assertOk();
    $this->actingAs($admin)->get(route('facturas.index'))->assertOk();
    $this->actingAs($admin)->get(route('cuentas-corrientes.index'))->assertOk();
    $this->actingAs($admin)->get(route('liquidaciones.index'))->assertOk();
    $this->actingAs($admin)->get(route('taller.index'))->assertOk();
});

test('printable views: work order voucher renders with vehicle details and items', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id, 'nombre_razon_social' => 'Transportes Chaco S.A.']);
    $vehiculo = Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'CHAC001',
        'modelo' => 'Toyota Hilux 2024',
    ]);

    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OT-PRINT-001',
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => OrigenOrden::Taller,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'total_general' => 500000,
        'created_by' => $user->id,
    ]);

    $response = $this->actingAs($user)->get(route('taller.print', $orden->id));
    $response->assertOk();
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Taller/Print')
        ->where('orden.numero_orden', 'OT-PRINT-001')
        ->where('orden.cliente.nombre_razon_social', 'Transportes Chaco S.A.')
        ->where('orden.vehiculo.patente', 'CHAC001')
        ->has('tenant')
    );
});

test('printable views: traditional tax invoice renders with legal timbrado and amounts', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id, 'nombre_razon_social' => 'Agroganadera del Norte S.R.L.']);

    $factura = Factura::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'timbrado' => '17458923',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'numero_factura' => '0000543',
        'fecha_emision' => now()->toDateString(),
        'condicion_venta' => 'contado',
        'razon_social_impresa' => 'Agroganadera del Norte S.R.L.',
        'ruc_ci_impreso' => '80045678-9',
        'total_exento' => 0,
        'total_gravado_5' => 0,
        'total_gravado_10' => 1000000,
        'total_iva_5' => 0,
        'total_iva_10' => 100000,
        'total_iva' => 100000,
        'total_factura' => 1100000,
        'estado' => 'emitida',
        'created_by' => $user->id,
    ]);

    $response = $this->actingAs($user)->get(route('facturas.print', $factura->id));
    $response->assertOk();
    $response->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Facturacion/Print')
        ->where('factura.timbrado', '17458923')
        ->where('factura.nro_completo', '001-001-0000543')
        ->where('factura.cliente.nombre_razon_social', 'Agroganadera del Norte S.R.L.')
        ->has('tenant')
    );
});

test('export streams: sales report streams csv with utf-8 bom and financial columns', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id, 'nombre_razon_social' => 'Flota Express S.A.']);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id, 'patente' => 'EXP123']);

    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OT-VENTAS-EXP',
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => OrigenOrden::Taller,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'total_gravado_10' => 454545,
        'total_iva_10' => 45455,
        'total_general' => 500000,
        'costo_total_historico' => 300000,
        'created_by' => $admin->id,
    ]);

    $response = $this->actingAs($admin)->get(route('reportes.export.ventas', [
        'fecha_desde' => now()->startOfMonth()->toDateString(),
        'fecha_hasta' => now()->toDateString(),
    ]));

    $response->assertOk();
    $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    expect($response->headers->get('Content-Disposition'))->toContain('attachment; filename=reporte_ventas_');

    // Capturar output stream
    ob_start();
    $response->sendContent();
    $content = ob_get_clean();

    // Comprobar UTF-8 BOM
    expect(str_starts_with($content, "\xEF\xBB\xBF"))->toBeTrue();

    // Comprobar cabeceras esperadas y datos de la orden
    expect($content)->toContain('N° Orden')
        ->and($content)->toContain('Total General')
        ->and($content)->toContain('OT-VENTAS-EXP')
        ->and($content)->toContain('Flota Express S.A.')
        ->and($content)->toContain('EXP123');
});

test('export streams: libro iva streams csv with debit and credit tax sections and fiscal summary', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id, 'nombre_razon_social' => 'Comercial del Este']);

    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OT-LIBRO-IVA',
        'cliente_id' => $cliente->id,
        'origen' => OrigenOrden::Taller,
        'fecha_emision' => now(),
        'estado_operativo' => EstadoOperativoOrden::Completada,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'total_gravado_10' => 909091,
        'total_iva_10' => 90909,
        'total_general' => 1000000,
        'created_by' => $admin->id,
    ]);

    $response = $this->actingAs($admin)->get(route('reportes.export.iva', [
        'fecha_desde' => now()->startOfMonth()->toDateString(),
        'fecha_hasta' => now()->toDateString(),
    ]));

    $response->assertOk();
    $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    expect($response->headers->get('Content-Disposition'))->toContain('attachment; filename=libro_iva_');

    ob_start();
    $response->sendContent();
    $content = ob_get_clean();

    expect(str_starts_with($content, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($content)->toContain('LIBRO VENTAS (DÉBITO FISCAL)')
        ->and($content)->toContain('LIBRO COMPRAS Y GASTOS (CRÉDITO FISCAL)')
        ->and($content)->toContain('LIQUIDACIÓN Y DETERMINACIÓN FISCAL DEL PERÍODO')
        ->and($content)->toContain('OT-LIBRO-IVA')
        ->and($content)->toContain('Comercial del Este');
});
