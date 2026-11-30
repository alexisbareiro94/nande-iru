<?php

namespace Database\Factories;

use App\Models\CategoriaGasto;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CategoriaGasto>
 */
class CategoriaGastoFactory extends Factory
{
    protected $model = CategoriaGasto::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'nombre' => fake()->unique()->words(2, true),
            'es_fijo' => fake()->boolean(40),
        ];
    }
}
