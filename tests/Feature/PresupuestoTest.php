<?php

use App\Enums\EstadoPresupuesto;
use App\Enums\RolUsuario;
use App\Enums\TipoItem;
use App\Models\CatalogoServicio;
use App\Models\Cliente;
use App\Models\Orden;
use App\Models\Presupuesto;
use App\Models\PresupuestoItem;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing presupuestos', function () {
    $this->get(route('presupuestos.index'))->assertRedirect(route('login'));
    $this->get(route('presupuestos.create'))->assertRedirect(route('login'));
});

test('user can list presupuestos with stats and filters', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $presupuesto = Presupuesto::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'estado' => EstadoPresupuesto::Emitido,
        'total_general' => 1500000,
    ]);

    $response = $this->actingAs($user)->get(route('presupuestos.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Presupuestos/Index')
            ->has('presupuestos.data', 1)
            ->where('presupuestos.data.0.numero_presupuesto', $presupuesto->numero_presupuesto)
            ->has('stats')
        );
});

test('user with role admin, jefe_taller, cajero or vendedor can create a presupuesto with items and financial calculation', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Vendedor]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);
    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'precio_venta_sugerido' => 550000,
        'tasa_iva' => 10,
    ]);
    $servicio = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'precio_base' => 120000,
        'tasa_iva' => 10,
    ]);

    $payload = [
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'dias_validez' => 15,
        'observaciones' => 'Presupuesto de 2 cubiertas y alineación',
        'items' => [
            [
                'tipo_item' => 'producto',
                'producto_id' => $producto->id,
                'cantidad' => 2,
                'precio_unitario_con_iva' => 550000,
                'descuento_monto' => 0,
            ],
            [
                'tipo_item' => 'servicio',
                'catalogo_servicio_id' => $servicio->id,
                'cantidad' => 1,
                'precio_unitario_con_iva' => 120000,
                'descuento_monto' => 0,
            ],
        ],
    ];

    $response = $this->actingAs($user)->post(route('presupuestos.store'), $payload);

    $presupuesto = Presupuesto::where('tenant_id', $tenant->id)->first();
    expect($presupuesto)->not->toBeNull();

    $response->assertRedirect(route('presupuestos.show', $presupuesto->id));
    $response->assertSessionHas('success');

    // Total expected: (2 * 550.000) + (1 * 120.000) = 1.220.000 Gs.
    expect((float) $presupuesto->total_general)->toEqual(1220000.0);
    expect($presupuesto->items)->toHaveCount(2);
    expect($presupuesto->estado)->toEqual(EstadoPresupuesto::Emitido);
    expect($presupuesto->numero_presupuesto)->toStartWith('COT-');
});

test('role lectura is forbidden from creating presupuestos', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Lectura]);

    $response = $this->actingAs($user)->post(route('presupuestos.store'), [
        'nombre_cliente' => 'Cliente Prospecto',
        'items' => [
            [
                'tipo_item' => 'servicio',
                'descripcion' => 'Alineación',
                'cantidad' => 1,
                'precio_unitario_con_iva' => 100000,
            ],
        ],
    ]);

    $response->assertForbidden();
});

test('user can view show and printable voucher of a presupuesto', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $presupuesto = Presupuesto::factory()->create(['tenant_id' => $tenant->id]);

    PresupuestoItem::factory()->create([
        'tenant_id' => $tenant->id,
        'presupuesto_id' => $presupuesto->id,
        'cantidad' => 1,
        'precio_unitario_con_iva' => 300000,
        'subtotal_bruto' => 300000,
    ]);

    $showResp = $this->actingAs($user)->get(route('presupuestos.show', $presupuesto->id));
    $showResp->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Presupuestos/Show')
            ->where('presupuesto.id', $presupuesto->id)
        );

    $printResp = $this->actingAs($user)->get(route('presupuestos.print', $presupuesto->id));
    $printResp->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Presupuestos/Print')
            ->where('presupuesto.id', $presupuesto->id)
        );
});

test('user can update a presupuesto before conversion', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $presupuesto = Presupuesto::factory()->create(['tenant_id' => $tenant->id, 'dias_validez' => 15]);

    $response = $this->actingAs($user)->put(route('presupuestos.update', $presupuesto->id), [
        'nombre_cliente' => 'Nombre Modificado',
        'dias_validez' => 30,
        'observaciones' => 'Observación actualizada',
    ]);

    $response->assertRedirect(route('presupuestos.show', $presupuesto->id));

    $presupuesto->refresh();
    expect($presupuesto->nombre_cliente)->toBe('Nombre Modificado');
    expect($presupuesto->dias_validez)->toBe(30);
});

test('presupuesto can be converted into a work order transferring all items and prices', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::JefeTaller]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id, 'kilometraje_actual' => 50000]);
    $producto = Producto::factory()->create(['tenant_id' => $tenant->id, 'stock_actual' => 10, 'precio_venta_sugerido' => 600000]);
    $servicio = CatalogoServicio::factory()->create(['tenant_id' => $tenant->id, 'precio_base' => 150000]);

    $presupuesto = Presupuesto::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'estado' => EstadoPresupuesto::Emitido,
    ]);

    PresupuestoItem::create([
        'tenant_id' => $tenant->id,
        'presupuesto_id' => $presupuesto->id,
        'tipo_item' => TipoItem::Producto,
        'producto_id' => $producto->id,
        'descripcion' => $producto->nombre,
        'cantidad' => 2,
        'precio_unitario_con_iva' => 600000,
        'descuento_monto' => 0,
        'precio_final_unitario' => 600000,
        'tasa_iva' => 10,
        'subtotal_bruto' => 1200000,
        'subtotal_iva' => 109090.91,
        'subtotal_neto_sin_iva' => 1090909.09,
    ]);

    PresupuestoItem::create([
        'tenant_id' => $tenant->id,
        'presupuesto_id' => $presupuesto->id,
        'tipo_item' => TipoItem::Servicio,
        'catalogo_servicio_id' => $servicio->id,
        'descripcion' => $servicio->nombre,
        'cantidad' => 1,
        'precio_unitario_con_iva' => 150000,
        'descuento_monto' => 0,
        'precio_final_unitario' => 150000,
        'tasa_iva' => 10,
        'subtotal_bruto' => 150000,
        'subtotal_iva' => 13636.36,
        'subtotal_neto_sin_iva' => 136363.64,
    ]);

    $payload = [
        'vehiculo_id' => $vehiculo->id,
        'kilometraje_ingreso' => 52000,
        'diagnostico_ingreso' => 'Cliente aprobó presupuesto #'.$presupuesto->numero_presupuesto,
        'checklist_recepcion' => [
            'nivel_combustible' => '3/4',
            'rueda_auxilio' => true,
            'llave_cruz' => true,
            'gato_hidraulico' => true,
            'tuerca_seguridad' => true,
        ],
    ];

    $response = $this->actingAs($user)->post(route('presupuestos.convertir', $presupuesto->id), $payload);

    $presupuesto->refresh();
    expect($presupuesto->estado)->toEqual(EstadoPresupuesto::Convertido);
    expect($presupuesto->orden_id)->not->toBeNull();
    expect($presupuesto->converted_at)->not->toBeNull();

    $orden = Orden::find($presupuesto->orden_id);
    expect($orden)->not->toBeNull();
    $response->assertRedirect(route('taller.show', $orden->id));

    // Verify items were transferred to Orden
    expect($orden->items)->toHaveCount(2);
    expect((float) $orden->total_general)->toEqual(1350000.0);
    expect($orden->ordenTrabajo->kilometraje_ingreso)->toBe(52000);
    expect($orden->ordenTrabajo->checklist_recepcion['nivel_combustible'])->toBe('3/4');
    expect($orden->ordenTrabajo->checklist_recepcion['rueda_auxilio'])->toBeTrue();
});

test('tenant isolation prevents accessing another tenants presupuestos', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $userA = User::factory()->create(['tenant_id' => $tenantA->id, 'rol' => RolUsuario::Admin]);
    $userB = User::factory()->create(['tenant_id' => $tenantB->id, 'rol' => RolUsuario::Admin]);

    $presupuestoA = Presupuesto::factory()->create(['tenant_id' => $tenantA->id]);

    $this->actingAs($userB)
        ->get(route('presupuestos.show', $presupuestoA->id))
        ->assertNotFound();
});
