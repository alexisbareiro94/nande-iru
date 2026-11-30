<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre_comercial' => fake()->company().' Taller',
            'razon_social' => fake()->company().' S.A.',
            'ruc' => fake()->unique()->numerify('########-#'),
            'telefono' => fake()->numerify('0981######'),
            'direccion' => fake()->address(),
            'configuracion' => [],
            'activo' => true,
        ];
    }
}
