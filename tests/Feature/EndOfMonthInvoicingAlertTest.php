<?php

use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\RolUsuario;
use App\Mail\AvisoFacturacionFinDeMesMail;
use App\Models\Cliente;
use App\Models\Orden;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use App\Services\EndOfMonthInvoicingReminderService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

test('end of month window calculation matches user requirements for 31, 30, and 28 day months', function () {
    $service = app(EndOfMonthInvoicingReminderService::class);

    // 1. Mes de 31 días (Ej: Enero 2026)
    // Fin de mes: 31. Notificación: a partir del 28 (3 días antes). Email: a partir del 30 (1 día antes).
    $jan15 = Carbon::parse('2026-01-15');
    $wJan15 = $service->getEndOfMonthWindow($jan15);
    expect($wJan15['days_in_month'])->toBe(31)
        ->and($wJan15['notification_start_date'])->toBe('2026-01-28')
        ->and($wJan15['email_start_date'])->toBe('2026-01-30')
        ->and($wJan15['is_notification_window_active'])->toBeFalse()
        ->and($wJan15['is_email_window_active'])->toBeFalse();

    // El 28 de enero: Notificación activa, Email aún no activo
    $jan28 = Carbon::parse('2026-01-28');
    $wJan28 = $service->getEndOfMonthWindow($jan28);
    expect($wJan28['is_notification_window_active'])->toBeTrue()
        ->and($wJan28['is_email_window_active'])->toBeFalse()
        ->and($wJan28['days_remaining'])->toBe(3);

    // El 30 de enero: Ambos activos (1 día antes de fin de mes)
    $jan30 = Carbon::parse('2026-01-30');
    $wJan30 = $service->getEndOfMonthWindow($jan30);
    expect($wJan30['is_notification_window_active'])->toBeTrue()
        ->and($wJan30['is_email_window_active'])->toBeTrue()
        ->and($wJan30['days_remaining'])->toBe(1);

    // El 31 de enero: Ambos activos (día final)
    $jan31 = Carbon::parse('2026-01-31');
    $wJan31 = $service->getEndOfMonthWindow($jan31);
    expect($wJan31['is_notification_window_active'])->toBeTrue()
        ->and($wJan31['is_email_window_active'])->toBeTrue()
        ->and($wJan31['days_remaining'])->toBe(0);

    // 2. Mes de 30 días (Ej: Abril 2026)
    // Fin de mes: 30. Notificación: a partir del 27 (3 días antes). Email: a partir del 29 (1 día antes).
    $apr27 = Carbon::parse('2026-04-27');
    $wApr27 = $service->getEndOfMonthWindow($apr27);
    expect($wApr27['notification_start_date'])->toBe('2026-04-27')
        ->and($wApr27['email_start_date'])->toBe('2026-04-29')
        ->and($wApr27['is_notification_window_active'])->toBeTrue()
        ->and($wApr27['is_email_window_active'])->toBeFalse();

    $apr29 = Carbon::parse('2026-04-29');
    $wApr29 = $service->getEndOfMonthWindow($apr29);
    expect($wApr29['is_notification_window_active'])->toBeTrue()
        ->and($wApr29['is_email_window_active'])->toBeTrue();

    // 3. Mes de 28 días (Febrero 2026)
    // Fin de mes: 28. Notificación: a partir del 25. Email: a partir del 27 (1 día antes).
    $feb25 = Carbon::parse('2026-02-25');
    $wFeb25 = $service->getEndOfMonthWindow($feb25);
    expect($wFeb25['notification_start_date'])->toBe('2026-02-25')
        ->and($wFeb25['email_start_date'])->toBe('2026-02-27')
        ->and($wFeb25['is_notification_window_active'])->toBeTrue()
        ->and($wFeb25['is_email_window_active'])->toBeFalse();

    $feb27 = Carbon::parse('2026-02-27');
    $wFeb27 = $service->getEndOfMonthWindow($feb27);
    expect($wFeb27['is_notification_window_active'])->toBeTrue()
        ->and($wFeb27['is_email_window_active'])->toBeTrue();
});

test('service summarizes accumulating orders correctly for a tenant', function () {
    $service = app(EndOfMonthInvoicingReminderService::class);
    $tenant = Tenant::factory()->create();

    $clienteA = Cliente::factory()->create(['tenant_id' => $tenant->id, 'nombre_razon_social' => 'Transportes A']);
    $clienteB = Cliente::factory()->create(['tenant_id' => $tenant->id, 'nombre_razon_social' => 'Logística B']);

    $vehiculoA = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $clienteA->id]);
    $vehiculoB = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $clienteB->id]);

    // Orden 1: Cliente A, Acumulada en cuenta, No facturada
    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $clienteA->id,
        'vehiculo_id' => $vehiculoA->id,
        'total_general' => 300000,
        'estado_pago' => EstadoPagoOrden::AcumuladoCuenta,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
        'estado_operativo' => EstadoOperativoOrden::Completada,
    ]);

    // Orden 2: Cliente A, Pagado pero No facturado
    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $clienteA->id,
        'vehiculo_id' => $vehiculoA->id,
        'total_general' => 200000,
        'estado_pago' => EstadoPagoOrden::Pagado,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
        'estado_operativo' => EstadoOperativoOrden::Completada,
    ]);

    // Orden 3: Cliente B, Acumulada en cuenta, Facturado Parcial
    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $clienteB->id,
        'vehiculo_id' => $vehiculoB->id,
        'total_general' => 500000,
        'estado_pago' => EstadoPagoOrden::AcumuladoCuenta,
        'estado_facturacion' => EstadoFacturacion::FacturadoParcial,
        'estado_operativo' => EstadoOperativoOrden::Completada,
    ]);

    // Orden 4: Orden ya Facturada Totalmente (no debe incluirse)
    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $clienteB->id,
        'vehiculo_id' => $vehiculoB->id,
        'total_general' => 1000000,
        'estado_facturacion' => EstadoFacturacion::FacturadoTotal,
    ]);

    // Orden 5: Orden Anulada (no debe incluirse)
    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $clienteB->id,
        'vehiculo_id' => $vehiculoB->id,
        'total_general' => 800000,
        'estado_operativo' => EstadoOperativoOrden::Anulada,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
    ]);

    $summary = $service->getAccumulatedOrdersSummary($tenant->id);

    expect($summary['total_ordenes'])->toBe(3)
        ->and($summary['total_monto'])->toBe(1000000.0)
        ->and($summary['ordenes_acumuladas_cuenta'])->toBe(2)
        ->and($summary['monto_acumulado_cuenta'])->toBe(800000.0)
        ->and($summary['clientes_afectados_count'])->toBe(2)
        ->and(count($summary['top_clientes']))->toBe(2);
});

test('in-app notification returns null outside window or without pending orders, and returns payload during window', function () {
    $service = app(EndOfMonthInvoicingReminderService::class);
    $tenant = Tenant::factory()->create();
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 450000,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
        'estado_operativo' => EstadoOperativoOrden::Completada,
    ]);

    // Fuera de ventana (10 de enero)
    $notifFuera = $service->getInAppNotification($tenant->id, Carbon::parse('2026-01-10'));
    expect($notifFuera)->toBeNull();

    // Dentro de ventana (28 de enero)
    $notifDentro = $service->getInAppNotification($tenant->id, Carbon::parse('2026-01-28'));
    expect($notifDentro)->not->toBeNull()
        ->and($notifDentro['activo'])->toBeTrue()
        ->and($notifDentro['ordenes_count'])->toBe(1)
        ->and($notifDentro['total_monto'])->toBe(450000.0)
        ->and($notifDentro['dias_restantes'])->toBe(3);
});

test('sendEndOfMonthEmail sends mailable to admins and cashiers 1 day before month end', function () {
    Mail::fake();

    $service = app(EndOfMonthInvoicingReminderService::class);
    $tenant = Tenant::factory()->create([
        'configuracion' => ['correo_empresa' => 'taller@empresa.com'],
    ]);

    // Crear admin y cajero
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
        'email' => 'admin@empresa.com',
        'activo' => true,
    ]);

    $cajero = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Cajero,
        'email' => 'cajero@empresa.com',
        'activo' => true,
    ]);

    // Crear vendedor (no debe recibir el email)
    User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Vendedor,
        'email' => 'vendedor@empresa.com',
        'activo' => true,
    ]);

    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'created_by' => $admin->id,
        'total_general' => 750000,
        'estado_pago' => EstadoPagoOrden::AcumuladoCuenta,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
        'estado_operativo' => EstadoOperativoOrden::Completada,
    ]);

    // 1. Si no estamos en la ventana de email (ej: 28 de enero, mes termina el 31) -> no envía a menos que se fuerce
    $resultEarly = $service->sendEndOfMonthEmail($tenant, Carbon::parse('2026-01-28'));
    expect($resultEarly['sent'])->toBeFalse()
        ->and($resultEarly['reason'])->toBe('fuera_de_ventana_de_email');
    Mail::assertNothingSent();

    // 2. En la fecha correspondiente: 30 de enero (1 día antes de 31)
    $resultEmailDate = $service->sendEndOfMonthEmail($tenant, Carbon::parse('2026-01-30'));
    expect($resultEmailDate['sent'])->toBeTrue();

    Mail::assertSent(AvisoFacturacionFinDeMesMail::class, 3); // admin, cajero, correo_empresa
    Mail::assertSent(AvisoFacturacionFinDeMesMail::class, fn ($mail) => $mail->hasTo('admin@empresa.com'));
    Mail::assertSent(AvisoFacturacionFinDeMesMail::class, fn ($mail) => $mail->hasTo('cajero@empresa.com'));
    Mail::assertSent(AvisoFacturacionFinDeMesMail::class, fn ($mail) => $mail->hasTo('taller@empresa.com'));
});

test('artisan command facturacion:alerta-cierre-mes runs successfully', function () {
    Mail::fake();

    $tenant = Tenant::factory()->create();
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 120000,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
        'estado_operativo' => EstadoOperativoOrden::Completada,
    ]);

    $this->artisan('facturacion:alerta-cierre-mes', [
        '--tenant' => $tenant->id,
        '--force' => true,
        '--test-email' => 'manual-test@example.com',
    ])
        ->assertSuccessful()
        ->expectsOutputToContain('Proceso completado.');

    Mail::assertSent(AvisoFacturacionFinDeMesMail::class, fn ($mail) => $mail->hasTo('manual-test@example.com'));
});

test('test-email web endpoint allows cashiers to dispatch test alert email from UI', function () {
    Mail::fake();

    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Cajero,
        'email' => 'cajero@test.com',
    ]);

    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'total_general' => 350000,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
        'estado_operativo' => EstadoOperativoOrden::Completada,
    ]);

    $response = $this->actingAs($cajero)
        ->post(route('facturas.alerta-fin-mes.test-email'), [
            'email' => 'cajero@test.com',
        ]);

    $response->assertSessionHas('success');
    Mail::assertSent(AvisoFacturacionFinDeMesMail::class, fn ($mail) => $mail->hasTo('cajero@test.com'));
});

test('inertia shares alertaFinDeMes prop to cashier during the notification window starting on the 28th', function () {
    // Viajar en el tiempo al 28 de enero de 2026 (3 días antes del 31)
    Carbon::setTestNow('2026-01-28 10:00:00');

    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Cajero,
    ]);

    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'created_by' => $cajero->id,
        'total_general' => 600000,
        'estado_facturacion' => EstadoFacturacion::NoFacturado,
        'estado_operativo' => EstadoOperativoOrden::Completada,
    ]);

    $response = $this->actingAs($cajero)
        ->get(route('facturas.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Facturacion/Index')
        ->has('alertaFinDeMes', fn ($alerta) => $alerta
            ->where('activo', true)
            ->where('ordenes_count', 1)
            ->where('total_monto', 600000)
            ->where('dias_restantes', 3)
            ->etc()
        )
    );

    // Restaurar fecha real
    Carbon::setTestNow();
});
