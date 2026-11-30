<?php

use App\Enums\CargoEmpleado;
use App\Models\Empleado;
use App\Models\Orden;
use App\Models\OrdenTrabajo;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing empleados', function () {
    $response = $this->get(route('empleados.index'));

    $response->assertRedirect(route('login'));
});

test('authenticated user can view empleados of their tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_completo' => 'Carlos Alineador',
    ]);
    Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_completo' => 'David Gomero',
    ]);

    $otherTenant = Tenant::factory()->create();
    Empleado::factory()->create([
        'tenant_id' => $otherTenant->id,
        'nombre_completo' => 'Empleado Otro Taller',
    ]);

    $response = $this->actingAs($user)->get(route('empleados.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Empleados/Index')
            ->has('empleados.data', 2)
            ->where('empleados.data.0.nombre_completo', 'Carlos Alineador')
            ->where('empleados.data.1.nombre_completo', 'David Gomero')
        );
});

test('user can search empleados by name or document', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_completo' => 'Roberto Benítez',
        'documento_ci' => '1234567',
    ]);
    Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_completo' => 'Mario Silva',
        'documento_ci' => '7654321',
    ]);

    $response = $this->actingAs($user)->get(route('empleados.index', ['search' => '1234567']));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('empleados.data', 1)
            ->where('empleados.data.0.nombre_completo', 'Roberto Benítez')
        );
});

test('user can filter empleados by cargo and modalidad', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'cargo' => CargoEmpleado::Alineador,
    ]);
    Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'cargo' => CargoEmpleado::Cajero,
    ]);

    $response = $this->actingAs($user)->get(route('empleados.index', ['cargo' => 'alineador']));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('empleados.data', 1)
            ->where('empleados.data.0.cargo', 'alineador')
        );
});

test('user can create a valid employee with salary and commission', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->post(route('empleados.store'), [
        'nombre_completo' => 'Esteban Gómez',
        'documento_ci' => '4567890',
        'telefono' => '0981 777888',
        'cargo' => 'alineador',
        'modalidad_pago' => 'mensual',
        'salario_base' => 3500000,
        'porcentaje_comision' => 10,
        'fecha_ingreso' => '2024-02-01',
        'activo' => true,
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('empleados', [
        'tenant_id' => $tenant->id,
        'nombre_completo' => 'Esteban Gómez',
        'documento_ci' => '4567890',
        'cargo' => 'alineador',
        'salario_base' => 3500000,
        'porcentaje_comision' => 10,
    ]);
});

test('employee document CI must be unique per tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'documento_ci' => '3334445',
    ]);

    $response = $this->actingAs($user)->post(route('empleados.store'), [
        'nombre_completo' => 'Duplicado CI',
        'documento_ci' => '3334445',
        'cargo' => 'gomero',
        'modalidad_pago' => 'mensual',
        'salario_base' => 3000000,
        'porcentaje_comision' => 5,
    ]);

    $response->assertSessionHasErrors('documento_ci');
});

test('same document CI can exist in different tenants without collision', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $userB = User::factory()->create(['tenant_id' => $tenantB->id]);

    Empleado::factory()->create([
        'tenant_id' => $tenantA->id,
        'documento_ci' => '3334445',
    ]);

    $response = $this->actingAs($userB)->post(route('empleados.store'), [
        'nombre_completo' => 'Empleado En Tenant B',
        'documento_ci' => '3334445',
        'cargo' => 'gomero',
        'modalidad_pago' => 'mensual',
        'salario_base' => 3000000,
        'porcentaje_comision' => 5,
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('empleados', [
        'tenant_id' => $tenantB->id,
        'documento_ci' => '3334445',
    ]);
});

test('user can update an employee', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $empleado = Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_completo' => 'Nombre Viejo',
        'salario_base' => 3000000,
        'cargo' => CargoEmpleado::Gomero,
    ]);

    $response = $this->actingAs($user)->put(route('empleados.update', $empleado), [
        'nombre_completo' => 'Nombre Nuevo',
        'documento_ci' => $empleado->documento_ci,
        'cargo' => 'alineador',
        'modalidad_pago' => 'mensual',
        'salario_base' => 4000000,
        'porcentaje_comision' => 12,
        'activo' => true,
    ]);

    $response->assertRedirect();
    $this->assertDatabaseHas('empleados', [
        'id' => $empleado->id,
        'nombre_completo' => 'Nombre Nuevo',
        'cargo' => 'alineador',
        'salario_base' => 4000000,
        'porcentaje_comision' => 12,
    ]);
});

test('user can delete an employee without work orders', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $empleado = Empleado::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->delete(route('empleados.destroy', $empleado));

    $response->assertRedirect();
    $this->assertDatabaseMissing('empleados', ['id' => $empleado->id]);
});

test('employee with assigned work orders cannot be deleted', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $empleado = Empleado::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id]);

    $orden = Orden::create([
        'tenant_id' => $tenant->id,
        'numero_orden' => 'OT-0002',
        'cliente_id' => $vehiculo->cliente_id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => 'taller',
        'created_by' => $user->id,
    ]);

    OrdenTrabajo::create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'vehiculo_id' => $vehiculo->id,
        'tecnico_principal_id' => $empleado->id,
        'fecha_ingreso' => now(),
    ]);

    $response = $this->actingAs($user)->delete(route('empleados.destroy', $empleado));

    $response->assertRedirect();
    $response->assertSessionHas('error');
    $this->assertDatabaseHas('empleados', ['id' => $empleado->id]);
});

test('user can create employee with user account and credentials to log in', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($admin)->post(route('empleados.store'), [
        'nombre_completo' => 'Carlos Mecánico',
        'documento_ci' => '4445556',
        'cargo' => 'mecanico',
        'modalidad_pago' => 'mensual',
        'salario_base' => 3800000,
        'porcentaje_comision' => 15,
        'crear_usuario' => true,
        'usuario_username' => 'carlos.mecanica',
        'usuario_password' => 'claveSegura88',
        'usuario_rol' => 'jefe_taller',
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect();

    $empleado = Empleado::where('documento_ci', '4445556')->first();
    expect($empleado)->not->toBeNull();
    expect($empleado->user_id)->not->toBeNull();

    $newUser = User::find($empleado->user_id);
    expect($newUser)->not->toBeNull();
    expect($newUser->username)->toBe('carlos.mecanica');
    expect($newUser->rol->value)->toBe('jefe_taller');

    // Test that the new employee can immediately log in with their username and password
    $this->post(route('logout'));
    $this->assertGuest();

    $loginResponse = $this->post('/login', [
        'email' => 'carlos.mecanica',
        'password' => 'claveSegura88',
    ]);

    $this->assertAuthenticated();
    $this->assertAuthenticatedAs($newUser);
    $loginResponse->assertRedirect(route('dashboard'));
});

test('employee creation with duplicate username fails validation in same tenant', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);

    User::factory()->create([
        'tenant_id' => $tenant->id,
        'username' => 'carlos.mecanica',
    ]);

    $response = $this->actingAs($admin)->post(route('empleados.store'), [
        'nombre_completo' => 'Otro Carlos',
        'documento_ci' => '9998881',
        'cargo' => 'alineador',
        'modalidad_pago' => 'mensual',
        'salario_base' => 3000000,
        'porcentaje_comision' => 5,
        'crear_usuario' => true,
        'usuario_username' => 'carlos.mecanica',
        'usuario_password' => 'password123',
    ]);

    $response->assertSessionHasErrors('usuario_username');
});

test('same username can be created for employees in different tenants', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $adminB = User::factory()->create(['tenant_id' => $tenantB->id]);

    User::factory()->create([
        'tenant_id' => $tenantA->id,
        'username' => 'carlos.mecanica',
    ]);

    $response = $this->actingAs($adminB)->post(route('empleados.store'), [
        'nombre_completo' => 'Carlos En Taller B',
        'documento_ci' => '9998882',
        'cargo' => 'alineador',
        'modalidad_pago' => 'mensual',
        'salario_base' => 3000000,
        'porcentaje_comision' => 5,
        'crear_usuario' => true,
        'usuario_username' => 'carlos.mecanica',
        'usuario_password' => 'password123',
    ]);

    $response->assertRedirect();
    $createdUser = User::withoutGlobalScope('tenant')
        ->where('tenant_id', $tenantB->id)
        ->where('username', 'carlos.mecanica')
        ->first();

    expect($createdUser)->not->toBeNull();
});

test('user can update employee credentials and password', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);

    $empleado = Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_completo' => 'Javier Gomero',
    ]);

    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'username' => 'javier.old',
        'password' => bcrypt('viejaClave123'),
    ]);

    $empleado->update(['user_id' => $user->id]);

    $response = $this->actingAs($admin)->put(route('empleados.update', $empleado), [
        'nombre_completo' => 'Javier Gomero Modificado',
        'documento_ci' => $empleado->documento_ci,
        'cargo' => 'gomero',
        'modalidad_pago' => 'mensual',
        'salario_base' => 3200000,
        'porcentaje_comision' => 8,
        'user_id' => $user->id,
        'usuario_username' => 'javier.nuevo',
        'usuario_password' => 'nuevaClave456',
        'activo' => true,
    ]);

    $response->assertRedirect();

    $user->refresh();
    expect($user->username)->toBe('javier.nuevo');

    // Test authentication with new password
    $this->post(route('logout'));
    $this->assertGuest();

    $this->post('/login', [
        'email' => 'javier.nuevo',
        'password' => 'nuevaClave456',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});
