<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('login page can be rendered', function () {
    $response = $this->get(route('login'));

    $response->assertOk();
});

test('login page does not enter infinite loop when remember token is present', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'remember_token' => Str::random(60),
    ]);

    /** @var SessionGuard $guard */
    $guard = Auth::guard('web');
    $recallerName = $guard->getRecallerName();
    $recallerValue = $user->id.'|'.$user->remember_token.'|'.$user->password;

    $response = $this->withCookie($recallerName, $recallerValue)->get(route('login'));

    // Should redirect to dashboard because user is automatically logged in via remember token
    $response->assertRedirect(route('dashboard'));
});

test('users can authenticate using login screen', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'password' => bcrypt('password123'),
    ]);

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password123',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard'));
});

test('users can authenticate using username instead of email', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'username' => 'mario.taller',
        'password' => bcrypt('secreto123'),
        'activo' => true,
    ]);

    $response = $this->post('/login', [
        'email' => 'mario.taller',
        'password' => 'secreto123',
    ]);

    $this->assertAuthenticated();
    $this->assertAuthenticatedAs($user);
    $response->assertRedirect(route('dashboard'));
});

test('inactive users cannot authenticate', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'username' => 'inactivo.user',
        'password' => bcrypt('secreto123'),
        'activo' => false,
    ]);

    $response = $this->post('/login', [
        'email' => 'inactivo.user',
        'password' => 'secreto123',
    ]);

    $this->assertGuest();
    $response->assertSessionHasErrors('email');
});

test('users can logout', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($user)->post(route('logout'));

    $this->assertGuest();
    $response->assertRedirect(route('login'));
});
