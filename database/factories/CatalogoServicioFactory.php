<?php

namespace Database\Factories;

use App\Enums\TasaIva;
use App\Models\CatalogoServicio;
use App\Models\Categoria;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogoServicio>
 */
class CatalogoServicioFactory extends Factory
{
    protected $model = CatalogoServicio::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $servicios = [
            'Alineación 3D Tren Delantero',
            'Balanceo Dinámico por Rueda',
            'Rotación de Cubiertas',
            'Parche Vulcanizado en Frío',
            'Reparación de Llanta',
            'Calibración con Nitrógeno',
        ];

        return [
            'tenant_id' => Tenant::factory(),
            'categoria_id' => fn (array $attributes) => Categoria::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'codigo' => fake()->unique()->numerify('SRV-###'),
            'nombre' => fake()->unique()->randomElement($servicios).' '.fake()->unique()->numerify('##'),
            'descripcion' => fake()->sentence(),
            'precio_base' => fake()->numberBetween(50000, 200000),
            'costo_operativo_estimado' => fake()->numberBetween(15000, 60000),
            'tasa_iva' => TasaIva::Iva10,
            'duracion_estimada_min' => fake()->randomElement([20, 30, 45, 60]),
            'activo' => true,
        ];
    }
}
