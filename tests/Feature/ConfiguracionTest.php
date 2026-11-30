<?php

use App\Actions\Facturacion\ConsolidatePendingInvoiceAction;
use App\Actions\Facturacion\GetNextInvoiceNumberAction;
use App\Enums\RolUsuario;
use App\Models\Caja;
use App\Models\Cliente;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\Timbrado;
use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing configuracion', function () {
    $response = $this->get(route('configuracion.index'));

    $response->assertRedirect(route('login'));
});

test('non-admin user cannot access configuracion panel', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Cajero,
    ]);

    $response = $this->actingAs($cajero)->get(route('configuracion.index'));

    $response->assertForbidden();
});

test('admin can view configuracion with company details, timbrados, and cajas', function () {
    $tenant = Tenant::factory()->create([
        'nombre_comercial' => 'Taller Central Ñande Irũ',
        'ruc' => '80055566-7',
    ]);
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    Timbrado::create([
        'tenant_id' => $tenant->id,
        'numero_timbrado' => '12345678',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'tipo_documento' => 'factura',
        'vigencia_desde' => now()->subMonth()->toDateString(),
        'vigencia_hasta' => now()->addMonths(6)->toDateString(),
        'rango_inicial' => 1,
        'rango_final' => 500,
        'numero_actual' => 15,
        'activo' => true,
        'es_predeterminado' => true,
    ]);

    Caja::create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Caja Pista 1',
        'codigo' => 'CAJA-01',
        'punto_expedicion_defecto' => '001',
        'activa' => true,
    ]);

    $response = $this->actingAs($admin)->get(route('configuracion.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Configuracion/Index')
            ->where('empresa.nombre_comercial', 'Taller Central Ñande Irũ')
            ->where('empresa.ruc', '80055566-7')
            ->has('timbrados', 1)
            ->where('timbrados.0.numero_timbrado', '12345678')
            ->has('cajas', 1)
            ->where('cajas.0.nombre', 'Caja Pista 1')
            ->has('stats')
        );
});

test('admin can update company profile and legal parameters', function () {
    $tenant = Tenant::factory()->create([
        'nombre_comercial' => 'Taller Original',
        'ruc' => '80011122-3',
    ]);
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    $response = $this->actingAs($admin)->put(route('configuracion.empresa.update'), [
        'nombre_comercial' => 'Ñande Irũ Centro Automotriz Moderno',
        'razon_social' => 'Roberto Benítez S.A.',
        'ruc' => '80099988-1',
        'telefono' => '021 555-8888',
        'direccion' => 'Avda. Eusebio Ayala km 5',
        'correo_empresa' => 'taller@nandeiru.com.py',
        'sitio_web' => 'https://nandeiru.com.py',
        'ciudad' => 'Fernando de la Mora',
        'departamento' => 'Central',
        'leyenda_legal_factura' => 'Original: Cliente / Duplicado: SET',
        'dias_alerta_vencimiento_timbrado' => 45,
        'porcentaje_alerta_agotamiento_timbrado' => 85,
    ]);

    $response->assertRedirect();

    $tenant->refresh();
    expect($tenant->nombre_comercial)->toBe('Ñande Irũ Centro Automotriz Moderno');
    expect($tenant->razon_social)->toBe('Roberto Benítez S.A.');
    expect($tenant->ruc)->toBe('80099988-1');
    expect($tenant->configuracion['correo_empresa'])->toBe('taller@nandeiru.com.py');
    expect($tenant->configuracion['ciudad'])->toBe('Fernando de la Mora');
    expect($tenant->configuracion['leyenda_legal_factura'])->toBe('Original: Cliente / Duplicado: SET');
    expect($tenant->configuracion['dias_alerta_vencimiento_timbrado'])->toBe(45);
});

test('admin can register a valid timbrado and set it as default', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    $response = $this->actingAs($admin)->post(route('configuracion.timbrados.store'), [
        'numero_timbrado' => '87654321',
        'establecimiento' => '001',
        'punto_expedicion' => '002',
        'tipo_documento' => 'factura',
        'vigencia_desde' => now()->toDateString(),
        'vigencia_hasta' => now()->addYear()->toDateString(),
        'rango_inicial' => 1,
        'rango_final' => 2000,
        'numero_actual' => 0,
        'activo' => true,
        'es_predeterminado' => true,
        'observaciones' => 'Autorización SET 2026',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('timbrados', [
        'tenant_id' => $tenant->id,
        'numero_timbrado' => '87654321',
        'establecimiento' => '001',
        'punto_expedicion' => '002',
        'rango_final' => 2000,
        'es_predeterminado' => true,
    ]);
});

test('timbrado validation fails if dates or ranges are invalid', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    // Test vigencia_hasta before vigencia_desde
    $response = $this->actingAs($admin)->post(route('configuracion.timbrados.store'), [
        'numero_timbrado' => '11223344',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'tipo_documento' => 'factura',
        'vigencia_desde' => '2026-10-01',
        'vigencia_hasta' => '2026-05-01',
        'rango_inicial' => 100,
        'rango_final' => 50,
        'activo' => true,
    ]);

    $response->assertSessionHasErrors(['vigencia_hasta', 'rango_final']);
});

test('admin can toggle timbrado status and change default timbrado', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    $timbrado1 = Timbrado::create([
        'tenant_id' => $tenant->id,
        'numero_timbrado' => '11111111',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'tipo_documento' => 'factura',
        'vigencia_desde' => now()->toDateString(),
        'vigencia_hasta' => now()->addYear()->toDateString(),
        'rango_inicial' => 1,
        'rango_final' => 1000,
        'activo' => true,
        'es_predeterminado' => true,
    ]);

    $timbrado2 = Timbrado::create([
        'tenant_id' => $tenant->id,
        'numero_timbrado' => '22222222',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'tipo_documento' => 'factura',
        'vigencia_desde' => now()->toDateString(),
        'vigencia_hasta' => now()->addYear()->toDateString(),
        'rango_inicial' => 1,
        'rango_final' => 1000,
        'activo' => true,
        'es_predeterminado' => false,
    ]);

    // Set timbrado 2 as default
    $this->actingAs($admin)
        ->patch(route('configuracion.timbrados.predeterminado', $timbrado2))
        ->assertRedirect();

    $timbrado1->refresh();
    $timbrado2->refresh();
    expect($timbrado1->es_predeterminado)->toBeFalse();
    expect($timbrado2->es_predeterminado)->toBeTrue();

    // Toggle timbrado 1 active status
    $this->actingAs($admin)
        ->patch(route('configuracion.timbrados.toggle-activo', $timbrado1))
        ->assertRedirect();

    $timbrado1->refresh();
    expect($timbrado1->activo)->toBeFalse();
});

test('GetNextInvoiceNumberAction uses active timbrado and alerts when near expiration', function () {
    $tenant = Tenant::factory()->create();
    $action = app(GetNextInvoiceNumberAction::class);

    // Timbrado expiring in 10 days
    Timbrado::create([
        'tenant_id' => $tenant->id,
        'numero_timbrado' => '99887766',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'tipo_documento' => 'factura',
        'vigencia_desde' => now()->subMonths(11)->toDateString(),
        'vigencia_hasta' => now()->addDays(10)->toDateString(),
        'rango_inicial' => 1,
        'rango_final' => 500,
        'numero_actual' => 50,
        'activo' => true,
        'es_predeterminado' => true,
    ]);

    $next = $action->execute($tenant->id);

    expect($next['timbrado'])->toBe('99887766');
    expect($next['numero_factura'])->toBe('0000051');
    expect($next['nro_completo'])->toBe('001-001-0000051');
    expect($next['alerta_vencimiento'])->toBeTrue();
    expect($next['alerta_agotamiento'])->toBeFalse();
    expect($next['dias_para_vencer'])->toBe(10);
});

test('GetNextInvoiceNumberAction alerts when 90 percent or more of range is exhausted', function () {
    $tenant = Tenant::factory()->create();
    $action = app(GetNextInvoiceNumberAction::class);

    // Timbrado with 950 of 1000 used (95%)
    Timbrado::create([
        'tenant_id' => $tenant->id,
        'numero_timbrado' => '55443322',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'tipo_documento' => 'factura',
        'vigencia_desde' => now()->subMonths(2)->toDateString(),
        'vigencia_hasta' => now()->addMonths(10)->toDateString(),
        'rango_inicial' => 1,
        'rango_final' => 1000,
        'numero_actual' => 950,
        'activo' => true,
        'es_predeterminado' => true,
    ]);

    $next = $action->execute($tenant->id);

    expect($next['timbrado'])->toBe('55443322');
    expect($next['alerta_agotamiento'])->toBeTrue();
    expect($next['porcentaje_utilizado'])->toBeGreaterThanOrEqual(90.0);
    expect($next['numeros_restantes'])->toBe(50);
});

test('invoice consolidation fails if timbrado is expired', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'ORD-EXP-01',
        'cliente_id' => $cliente->id,
        'subtotal_bruto' => 100000,
        'total_general' => 100000,
        'created_by' => $admin->id,
    ]);

    OrdenItem::factory()->servicio()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'descripcion_historica' => 'Alineación Láser',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 100000,
        'precio_final_unitario' => 100000,
        'subtotal_bruto' => 100000,
    ]);

    // Expired timbrado
    Timbrado::create([
        'tenant_id' => $tenant->id,
        'numero_timbrado' => '77665544',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'tipo_documento' => 'factura',
        'vigencia_desde' => now()->subYear()->toDateString(),
        'vigencia_hasta' => now()->subDays(5)->toDateString(),
        'rango_inicial' => 1,
        'rango_final' => 500,
        'numero_actual' => 10,
        'activo' => true,
        'es_predeterminado' => true,
    ]);

    $action = app(ConsolidatePendingInvoiceAction::class);

    expect(fn () => $action->execute($tenant->id, $admin->id, [
        'cliente_id' => $cliente->id,
        'timbrado' => '77665544',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'numero_factura' => '0000011',
        'orden_ids' => [$orden->id],
    ]))->toThrow(DomainException::class, 'vencido');
});

test('invoice consolidation fails if invoice number is out of authorized range', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'ORD-RNG-01',
        'cliente_id' => $cliente->id,
        'subtotal_bruto' => 150000,
        'total_general' => 150000,
        'created_by' => $admin->id,
    ]);

    OrdenItem::factory()->servicio()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'descripcion_historica' => 'Balanceo Completo',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 150000,
        'precio_final_unitario' => 150000,
        'subtotal_bruto' => 150000,
    ]);

    Timbrado::create([
        'tenant_id' => $tenant->id,
        'numero_timbrado' => '33445566',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'tipo_documento' => 'factura',
        'vigencia_desde' => now()->subMonth()->toDateString(),
        'vigencia_hasta' => now()->addMonths(6)->toDateString(),
        'rango_inicial' => 1,
        'rango_final' => 100,
        'numero_actual' => 10,
        'activo' => true,
        'es_predeterminado' => true,
    ]);

    $action = app(ConsolidatePendingInvoiceAction::class);

    // Number 150 exceeds max range 100
    expect(fn () => $action->execute($tenant->id, $admin->id, [
        'cliente_id' => $cliente->id,
        'timbrado' => '33445566',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'numero_factura' => '0000150',
        'orden_ids' => [$orden->id],
    ]))->toThrow(DomainException::class, 'fuera del rango autorizado');
});

test('invoice consolidation updates timbrado numero_actual and links timbrado_id', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'ORD-OK-01',
        'cliente_id' => $cliente->id,
        'subtotal_bruto' => 200000,
        'total_general' => 200000,
        'created_by' => $admin->id,
    ]);

    OrdenItem::factory()->servicio()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'descripcion_historica' => 'Servicio Completo',
        'cantidad' => 1,
        'precio_unitario_con_iva' => 200000,
        'precio_final_unitario' => 200000,
        'subtotal_bruto' => 200000,
    ]);

    $timbrado = Timbrado::create([
        'tenant_id' => $tenant->id,
        'numero_timbrado' => '44556677',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'tipo_documento' => 'factura',
        'vigencia_desde' => now()->subMonth()->toDateString(),
        'vigencia_hasta' => now()->addMonths(6)->toDateString(),
        'rango_inicial' => 1,
        'rango_final' => 500,
        'numero_actual' => 25,
        'activo' => true,
        'es_predeterminado' => true,
    ]);

    $action = app(ConsolidatePendingInvoiceAction::class);

    $factura = $action->execute($tenant->id, $admin->id, [
        'cliente_id' => $cliente->id,
        'timbrado' => '44556677',
        'establecimiento' => '001',
        'punto_expedicion' => '001',
        'numero_factura' => '0000026',
        'orden_ids' => [$orden->id],
    ]);

    expect($factura->timbrado_id)->toBe($timbrado->id);

    $timbrado->refresh();
    expect($timbrado->numero_actual)->toBe(26);
});

test('admin can create, update, and manage multiple cajas safely', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    // Create Caja
    $this->actingAs($admin)->post(route('configuracion.cajas.store'), [
        'nombre' => 'Caja Mostrador 2',
        'codigo' => 'CAJA-02',
        'punto_expedicion_defecto' => '002',
        'descripcion' => 'Ubicada en planta alta',
        'activa' => true,
    ])->assertRedirect();

    $caja = Caja::where('nombre', 'Caja Mostrador 2')->first();
    expect($caja)->not->toBeNull();
    expect($caja->codigo)->toBe('CAJA-02');
    expect($caja->punto_expedicion_defecto)->toBe('002');

    // Update Caja
    $this->actingAs($admin)->put(route('configuracion.cajas.update', $caja), [
        'nombre' => 'Caja Mostrador 2 Modificada',
        'codigo' => 'CAJA-02B',
        'punto_expedicion_defecto' => '002',
        'descripcion' => 'Descripción actualizada',
        'activa' => true,
    ])->assertRedirect();

    $caja->refresh();
    expect($caja->nombre)->toBe('Caja Mostrador 2 Modificada');

    // Toggle active
    $this->actingAs($admin)->patch(route('configuracion.cajas.toggle-activa', $caja))->assertRedirect();
    $caja->refresh();
    expect($caja->activa)->toBeFalse();

    // Delete caja without sessions
    $this->actingAs($admin)->delete(route('configuracion.cajas.destroy', $caja))->assertRedirect();
    expect(Caja::find($caja->id))->toBeNull();
});

test('caja with session history cannot be deleted', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    $caja = Caja::create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Caja con Sesiones',
        'activa' => true,
    ]);

    SesionCaja::create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $admin->id,
        'fecha_apertura' => now(),
        'monto_apertura_efectivo' => 200000,
        'estado' => 'cerrada',
    ]);

    $response = $this->actingAs($admin)->delete(route('configuracion.cajas.destroy', $caja));
    $response->assertRedirect();
    $response->assertSessionHas('error');

    expect(Caja::find($caja->id))->not->toBeNull();
});
