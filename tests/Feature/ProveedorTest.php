<?php

use App\Models\Compra;
use App\Models\Proveedor;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing proveedores', function () {
    $response = $this->get(route('proveedores.index'));

    $response->assertRedirect(route('login'));
});

test('authenticated user can view proveedores of their tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $prov1 = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'razon_social' => 'Distribuidora Alfa S.A.',
        'ruc' => '80011111-1',
    ]);
    $prov2 = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'razon_social' => 'Distribuidora Beta S.R.L.',
        'ruc' => '80022222-2',
    ]);

    $otherTenant = Tenant::factory()->create();
    Proveedor::factory()->create([
        'tenant_id' => $otherTenant->id,
        'razon_social' => 'Distribuidora Gamma Ajena',
    ]);

    $response = $this->actingAs($user)->get(route('proveedores.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Catalogos/Proveedores/Index')
            ->has('proveedores.data', 2)
            ->where('proveedores.data.0.razon_social', 'Distribuidora Alfa S.A.')
            ->where('proveedores.data.1.razon_social', 'Distribuidora Beta S.R.L.')
        );
});

test('user can search proveedores by ruc or razon social', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'razon_social' => 'Neumáticos del Sur',
        'ruc' => '80099999-9',
    ]);
    Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'razon_social' => 'Gomería Central Mayorista',
        'ruc' => '80088888-8',
    ]);

    $response = $this->actingAs($user)->get(route('proveedores.index', ['search' => '80099999-9']));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('proveedores.data', 1)
            ->where('proveedores.data.0.razon_social', 'Neumáticos del Sur')
        );
});

test('user can create a proveedor with bank details and contacts', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $data = [
        'razon_social' => 'Importadora Continental S.A.',
        'ruc' => '80033333-3',
        'telefono' => '021 444-5555',
        'email' => 'ventas@continental.com.py',
        'direccion' => 'Av. San Martín 850, Asunción',
        'datos_bancarios' => [
            'banco' => 'Banco Continental',
            'titular' => 'Importadora Continental S.A.',
            'numero_cuenta' => '15-998877-01',
            'tipo_cuenta' => 'Cuenta Corriente',
            'alias_cbu' => 'CONTINENTAL.PY',
        ],
        'contactos' => [
            [
                'nombre' => 'Carlos Benítez',
                'telefono' => '0981 112233',
                'email' => 'carlos@continental.com.py',
                'cargo' => 'Gerente de Ventas Mayoristas',
            ],
            [
                'nombre' => 'María López',
                'telefono' => '0971 445566',
                'email' => 'maria@continental.com.py',
                'cargo' => 'Cobranzas y Facturación',
            ],
        ],
    ];

    $response = $this->actingAs($user)->post(route('proveedores.store'), $data);

    $response->assertRedirect();

    $this->assertDatabaseHas('proveedores', [
        'tenant_id' => $tenant->id,
        'razon_social' => 'Importadora Continental S.A.',
        'ruc' => '80033333-3',
    ]);

    $proveedor = Proveedor::where('tenant_id', $tenant->id)->where('ruc', '80033333-3')->first();
    expect($proveedor)->not->toBeNull();
    expect($proveedor->datos_bancarios['banco'])->toBe('Banco Continental');
    expect($proveedor->datos_bancarios['numero_cuenta'])->toBe('15-998877-01');
    expect($proveedor->contactos)->toHaveCount(2);

    $this->assertDatabaseHas('proveedor_contactos', [
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'nombre' => 'Carlos Benítez',
        'cargo' => 'Gerente de Ventas Mayoristas',
    ]);
});

test('proveedor ruc must be unique per tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'ruc' => '80044444-4',
    ]);

    $response = $this->actingAs($user)->post(route('proveedores.store'), [
        'razon_social' => 'Otra Empresa Repetida',
        'ruc' => '80044444-4',
    ]);

    $response->assertSessionHasErrors('ruc');
});

test('same proveedor ruc can exist in different tenants without collision', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $userB = User::factory()->create(['tenant_id' => $tenantB->id]);

    Proveedor::factory()->create([
        'tenant_id' => $tenantA->id,
        'ruc' => '80055555-5',
    ]);

    $response = $this->actingAs($userB)->post(route('proveedores.store'), [
        'razon_social' => 'Mismo Distribuidor en Taller B',
        'ruc' => '80055555-5',
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('proveedores', [
        'tenant_id' => $tenantB->id,
        'ruc' => '80055555-5',
    ]);
});

test('user can update proveedor and sync commercial contacts', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $proveedor = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'razon_social' => 'Razón Original S.A.',
        'ruc' => '80066666-6',
    ]);

    $contacto1 = $proveedor->contactos()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Contacto Antiguo',
        'cargo' => 'Ventas',
    ]);

    $updateData = [
        'razon_social' => 'Razón Modificada S.A.',
        'ruc' => '80066666-6',
        'telefono' => '021 999-8888',
        'contactos' => [
            [
                'id' => $contacto1->id,
                'nombre' => 'Contacto Antiguo Renombrado',
                'cargo' => 'Jefe de Ventas',
            ],
            [
                'nombre' => 'Nuevo Contacto Añadido',
                'cargo' => 'Logística',
            ],
        ],
    ];

    $response = $this->actingAs($user)->put(route('proveedores.update', $proveedor), $updateData);

    $response->assertRedirect();

    $this->assertDatabaseHas('proveedores', [
        'id' => $proveedor->id,
        'razon_social' => 'Razón Modificada S.A.',
        'telefono' => '021 999-8888',
    ]);

    $this->assertDatabaseHas('proveedor_contactos', [
        'id' => $contacto1->id,
        'nombre' => 'Contacto Antiguo Renombrado',
        'cargo' => 'Jefe de Ventas',
    ]);

    $this->assertDatabaseHas('proveedor_contactos', [
        'proveedor_id' => $proveedor->id,
        'nombre' => 'Nuevo Contacto Añadido',
    ]);
});

test('user can delete a proveedor without purchases', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $proveedor = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
    ]);

    $contacto = $proveedor->contactos()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Contacto Efímero',
    ]);

    $response = $this->actingAs($user)->delete(route('proveedores.destroy', $proveedor));

    $response->assertRedirect();
    $this->assertDatabaseMissing('proveedores', ['id' => $proveedor->id]);
    $this->assertDatabaseMissing('proveedor_contactos', ['id' => $contacto->id]);
});

test('proveedor with purchases cannot be deleted', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $proveedor = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
    ]);

    Compra::create([
        'tenant_id' => $tenant->id,
        'proveedor_id' => $proveedor->id,
        'nro_factura_compra' => '001-001-0001234',
        'fecha_compra' => now()->toDateString(),
        'total' => 5000000,
        'created_by' => $user->id,
    ]);

    $response = $this->actingAs($user)->delete(route('proveedores.destroy', $proveedor));

    $response->assertRedirect();
    $response->assertSessionHas('error');
    $this->assertDatabaseHas('proveedores', ['id' => $proveedor->id]);
});
