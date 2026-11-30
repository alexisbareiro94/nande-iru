<?php

namespace Database\Factories;

use App\Models\Proveedor;
use App\Models\ProveedorContacto;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProveedorContacto>
 */
class ProveedorContactoFactory extends Factory
{
    protected $model = ProveedorContacto::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => function (array $attributes) {
                if (isset($attributes['proveedor_id'])) {
                    $proveedor = Proveedor::find($attributes['proveedor_id']);
                    if ($proveedor instanceof Proveedor) {
                        return $proveedor->tenant_id;
                    }
                }

                return Tenant::factory();
            },
            'proveedor_id' => Proveedor::factory(),
            'nombre' => fake()->name(),
            'telefono' => fake()->numerify('0971######'),
            'email' => fake()->safeEmail(),
            'cargo' => fake()->randomElement(['Asesor de Ventas', 'Gerente Comercial', 'Cobranzas', 'Logística']),
        ];
    }
}
