<?php

use App\Enums\CargoEmpleado;
use App\Models\Empleado;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing profile', function () {
    $this->get(route('profile.edit'))->assertRedirect(route('login'));
});

test('authenticated user can view their profile and linked employee info', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->cajero()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Roberto Operador',
        'email' => 'roberto@taller.com',
    ]);

    $empleado = Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'nombre_completo' => 'Roberto Operador Benítez',
        'cargo' => CargoEmpleado::Cajero,
    ]);

    $response = $this->actingAs($user)->get(route('profile.edit'));

    $response->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Perfil/Index')
            ->where('user.name', 'Roberto Operador')
            ->where('user.email', 'roberto@taller.com')
            ->where('user.empleado.nombre_completo', 'Roberto Operador Benítez')
        );
});

test('user can update their name and email', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Antiguo Nombre',
        'email' => 'antiguo@taller.com',
    ]);

    $response = $this->actingAs($user)->put(route('profile.update'), [
        'name' => 'Nuevo Nombre',
        'email' => 'nuevo@taller.com',
    ]);

    $response->assertRedirect(route('profile.edit'));
    $response->assertSessionHas('success');

    $user->refresh();
    expect($user->name)->toBe('Nuevo Nombre')
        ->and($user->email)->toBe('nuevo@taller.com');
});

test('user cannot update email to another users email in the same tenant', function () {
    $tenant = Tenant::factory()->create();
    User::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'ocupado@taller.com',
    ]);

    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'mio@taller.com',
    ]);

    $response = $this->actingAs($user)->put(route('profile.update'), [
        'name' => 'Mi Nombre',
        'email' => 'ocupado@taller.com',
    ]);

    $response->assertSessionHasErrors(['email']);
});

test('user can update their password when providing correct current password', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'password' => Hash::make('password123'),
    ]);

    $response = $this->actingAs($user)->put(route('profile.password.update'), [
        'current_password' => 'password123',
        'password' => 'nuevaContrasena999',
        'password_confirmation' => 'nuevaContrasena999',
    ]);

    $response->assertRedirect(route('profile.edit'));
    $response->assertSessionHas('success');

    $user->refresh();
    expect(Hash::check('nuevaContrasena999', $user->password))->toBeTrue();
});

test('password update fails when current password is wrong', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'password' => Hash::make('password123'),
    ]);

    $response = $this->actingAs($user)->put(route('profile.password.update'), [
        'current_password' => 'password_erronea',
        'password' => 'nuevaContrasena999',
        'password_confirmation' => 'nuevaContrasena999',
    ]);

    $response->assertSessionHasErrors(['current_password']);
    $user->refresh();
    expect(Hash::check('password123', $user->password))->toBeTrue();
});

test('password update fails when confirmation does not match', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'password' => Hash::make('password123'),
    ]);

    $response = $this->actingAs($user)->put(route('profile.password.update'), [
        'current_password' => 'password123',
        'password' => 'nuevaContrasena999',
        'password_confirmation' => 'no_coincide',
    ]);

    $response->assertSessionHasErrors(['password']);
});
