<?php

namespace Database\Factories;

use App\Enums\RolUsuario;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->name(),
            'username' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'rol' => RolUsuario::Admin,
            'activo' => true,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function cajero(): static
    {
        return $this->state(fn (array $attributes) => [
            'rol' => RolUsuario::Cajero,
        ]);
    }

    public function jefeTaller(): static
    {
        return $this->state(fn (array $attributes) => [
            'rol' => RolUsuario::JefeTaller,
        ]);
    }

    public function vendedor(): static
    {
        return $this->state(fn (array $attributes) => [
            'rol' => RolUsuario::Vendedor,
        ]);
    }

    public function lectura(): static
    {
        return $this->state(fn (array $attributes) => [
            'rol' => RolUsuario::Lectura,
        ]);
    }

    public function inactivo(): static
    {
        return $this->state(fn (array $attributes) => [
            'activo' => false,
        ]);
    }
}
