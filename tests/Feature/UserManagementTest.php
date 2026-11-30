<?php

use App\Enums\CargoEmpleado;
use App\Enums\RolUsuario;
use App\Models\Empleado;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing usuarios', function () {
    $response = $this->get(route('usuarios.index'));

    $response->assertRedirect(route('login'));
});

test('non-admin users cannot access user management', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->cajero()->create(['tenant_id' => $tenant->id]);
    $vendedor = User::factory()->vendedor()->create(['tenant_id' => $tenant->id]);
    $jefeTaller = User::factory()->jefeTaller()->create(['tenant_id' => $tenant->id]);
    $lectura = User::factory()->lectura()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($cajero)->get(route('usuarios.index'))->assertForbidden();
    $this->actingAs($vendedor)->get(route('usuarios.index'))->assertForbidden();
    $this->actingAs($jefeTaller)->get(route('usuarios.index'))->assertForbidden();
    $this->actingAs($lectura)->get(route('usuarios.index'))->assertForbidden();
});

test('admin can view user list and only see users from their tenant', function () {
    $tenant1 = Tenant::factory()->create();
    $admin1 = User::factory()->create([
        'tenant_id' => $tenant1->id,
        'name' => 'Admin Taller 1',
        'email' => 'admin1@taller.com',
    ]);
    $cajero1 = User::factory()->cajero()->create([
        'tenant_id' => $tenant1->id,
        'name' => 'Cajero Taller 1',
    ]);

    $tenant2 = Tenant::factory()->create();
    $admin2 = User::factory()->create([
        'tenant_id' => $tenant2->id,
        'name' => 'Admin Taller 2',
        'email' => 'admin2@taller.com',
    ]);

    $response = $this->actingAs($admin1)->get(route('usuarios.index'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Usuarios/Index')
            ->has('users.data', 2)
            ->where('users.data.0.name', 'Admin Taller 1')
            ->where('users.data.1.name', 'Cajero Taller 1')
            ->has('roles')
            ->has('stats')
        );
});

test('admin can search and filter users by role and status', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Pedro Administrador',
        'email' => 'pedro@taller.com',
        'activo' => true,
    ]);
    $cajero = User::factory()->cajero()->create([
        'tenant_id' => $tenant->id,
        'name' => 'María Cajera',
        'email' => 'maria@taller.com',
        'activo' => true,
    ]);
    $inactivo = User::factory()->vendedor()->inactivo()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Lucas Inactivo',
        'email' => 'lucas@taller.com',
    ]);

    // Search by name
    $this->actingAs($admin)
        ->get(route('usuarios.index', ['search' => 'María']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.name', 'María Cajera')
        );

    // Filter by role
    $this->actingAs($admin)
        ->get(route('usuarios.index', ['rol' => 'cajero']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.name', 'María Cajera')
        );

    // Filter by inactive status
    $this->actingAs($admin)
        ->get(route('usuarios.index', ['activo' => false]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.name', 'Lucas Inactivo')
        );
});

test('admin can create a user and optionally link an employee', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);

    $empleado = Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_completo' => 'Gustavo Mecánico',
        'cargo' => CargoEmpleado::Mecanico,
        'user_id' => null,
    ]);

    $response = $this->actingAs($admin)->post(route('usuarios.store'), [
        'name' => 'Gustavo Usuario',
        'email' => 'gustavo@taller.com',
        'password' => 'secret1234',
        'rol' => 'jefe_taller',
        'activo' => true,
        'empleado_id' => $empleado->id,
    ]);

    $response->assertRedirect(route('usuarios.index'));
    $response->assertSessionHas('success');

    $newUser = User::where('email', 'gustavo@taller.com')->first();
    expect($newUser)->not->toBeNull()
        ->and($newUser->name)->toBe('Gustavo Usuario')
        ->and($newUser->rol)->toBe(RolUsuario::JefeTaller)
        ->and($newUser->tenant_id)->toBe($tenant->id)
        ->and(Hash::check('secret1234', $newUser->password))->toBeTrue();

    // Verify employee was linked
    $empleado->refresh();
    expect($empleado->user_id)->toBe($newUser->id);
});

test('cannot create a user with duplicate email in the same tenant', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'existente@taller.com',
    ]);

    $response = $this->actingAs($admin)->post(route('usuarios.store'), [
        'name' => 'Otro Usuario',
        'email' => 'existente@taller.com',
        'password' => 'password123',
        'rol' => 'cajero',
    ]);

    $response->assertSessionHasErrors(['email']);
});

test('can create user with same email if they belong to different tenants', function () {
    $tenant1 = Tenant::factory()->create();
    User::factory()->create([
        'tenant_id' => $tenant1->id,
        'email' => 'comun@empresa.com',
    ]);

    $tenant2 = Tenant::factory()->create();
    $admin2 = User::factory()->create(['tenant_id' => $tenant2->id]);

    $response = $this->actingAs($admin2)->post(route('usuarios.store'), [
        'name' => 'Operador Tenant 2',
        'email' => 'comun@empresa.com',
        'password' => 'password123',
        'rol' => 'vendedor',
    ]);

    $response->assertRedirect(route('usuarios.index'));
    expect(User::withoutGlobalScope('tenant')->where('email', 'comun@empresa.com')->count())->toBe(2);
});

test('admin can update a user details, role and password', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $user = User::factory()->cajero()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Nombre Anterior',
        'email' => 'anterior@taller.com',
    ]);

    $response = $this->actingAs($admin)->put(route('usuarios.update', $user), [
        'name' => 'Nombre Modificado',
        'email' => 'modificado@taller.com',
        'rol' => 'jefe_taller',
        'activo' => true,
        'password' => 'nuevoPassword123',
    ]);

    $response->assertRedirect(route('usuarios.index'));

    $user->refresh();
    expect($user->name)->toBe('Nombre Modificado')
        ->and($user->email)->toBe('modificado@taller.com')
        ->and($user->rol)->toBe(RolUsuario::JefeTaller)
        ->and(Hash::check('nuevoPassword123', $user->password))->toBeTrue();
});

test('admin can link and unlink an employee when updating a user', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);

    $empleado = Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => null,
    ]);

    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    // Link employee
    $this->actingAs($admin)->put(route('usuarios.update', $user), [
        'name' => $user->name,
        'email' => $user->email,
        'rol' => $user->rol->value,
        'activo' => true,
        'empleado_id' => $empleado->id,
    ]);

    $empleado->refresh();
    expect($empleado->user_id)->toBe($user->id);

    // Unlink employee
    $this->actingAs($admin)->put(route('usuarios.update', $user), [
        'name' => $user->name,
        'email' => $user->email,
        'rol' => $user->rol->value,
        'activo' => true,
        'empleado_id' => null,
    ]);

    $empleado->refresh();
    expect($empleado->user_id)->toBeNull();
});

test('admin cannot deactivate own account or revoke own admin role', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
        'activo' => true,
    ]);

    // Attempt to deactivate self via update
    $response = $this->actingAs($admin)->put(route('usuarios.update', $admin), [
        'name' => $admin->name,
        'email' => $admin->email,
        'rol' => RolUsuario::Admin->value,
        'activo' => false,
    ]);
    $response->assertSessionHas('error', 'No puedes desactivar tu propia cuenta de usuario.');
    expect($admin->fresh()->activo)->toBeTrue();

    // Attempt to remove admin role from self
    $responseRole = $this->actingAs($admin)->put(route('usuarios.update', $admin), [
        'name' => $admin->name,
        'email' => $admin->email,
        'rol' => RolUsuario::Cajero->value,
        'activo' => true,
    ]);
    $responseRole->assertSessionHas('error', 'No puedes revocar tu propio rol de administrador.');
    expect($admin->fresh()->rol)->toBe(RolUsuario::Admin);

    // Attempt to toggle status of self
    $responseToggle = $this->actingAs($admin)->patch(route('usuarios.toggle-activo', $admin));
    $responseToggle->assertSessionHas('error', 'No puedes desactivar tu propia cuenta de usuario.');
    expect($admin->fresh()->activo)->toBeTrue();
});

test('admin can toggle active status of another user', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $operator = User::factory()->create([
        'tenant_id' => $tenant->id,
        'activo' => true,
    ]);

    $this->actingAs($admin)
        ->patch(route('usuarios.toggle-activo', $operator))
        ->assertRedirect();

    expect($operator->fresh()->activo)->toBeFalse();

    $this->actingAs($admin)
        ->patch(route('usuarios.toggle-activo', $operator))
        ->assertRedirect();

    expect($operator->fresh()->activo)->toBeTrue();
});
