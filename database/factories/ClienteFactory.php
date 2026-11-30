<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cliente>
 */
class ClienteFactory extends Factory
{
    protected $model = Cliente::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'nombre_razon_social' => fake()->company(),
            'ruc_ci' => fake()->unique()->numerify('########-#'),
            'telefono' => fake()->numerify('0981######'),
            'email' => fake()->unique()->safeEmail(),
            'direccion' => fake()->address(),
            'permite_cuenta_corriente' => true,
            'limite_credito' => fake()->randomElement([0, 5000000, 10000000, 25000000]),
            'saldo_pendiente_cache' => 0,
            'notas' => fake()->optional()->sentence(),
            'activo' => true,
        ];
    }

    public function sinCuentaCorriente(): static
    {
        return $this->state(fn (array $attributes) => [
            'permite_cuenta_corriente' => false,
            'limite_credito' => 0,
        ]);
    }

    public function inactivo(): static
    {
        return $this->state(fn (array $attributes) => [
            'activo' => false,
        ]);
    }
}
