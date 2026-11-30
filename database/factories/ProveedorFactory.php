<?php

namespace Database\Factories;

use App\Models\Proveedor;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Proveedor>
 */
class ProveedorFactory extends Factory
{
    protected $model = Proveedor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'razon_social' => fake()->company().' S.A.',
            'ruc' => fake()->unique()->numerify('########-#'),
            'telefono' => fake()->numerify('0981######'),
            'email' => fake()->unique()->companyEmail(),
            'direccion' => fake()->address(),
            'datos_bancarios' => [
                'banco' => 'Banco Continental',
                'titular' => fake()->company(),
                'numero_cuenta' => fake()->numerify('##########'),
                'tipo_cuenta' => 'Cuenta Corriente',
            ],
        ];
    }
}
