<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Marca;
use App\Models\Tenant;
use App\Models\Vehiculo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehiculo>
 */
class VehiculoFactory extends Factory
{
    protected $model = Vehiculo::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $medidas = ['175/70 R13', '185/65 R14', '195/65 R15', '205/55 R16', '225/45 R17', '265/70 R16', '275/65 R17'];
        $modelos = ['Hilux D/C', 'Corolla', 'D-Max', 'Ranger', 'L200 Triton', 'Gol Trend', 'S10 High Country'];

        return [
            'tenant_id' => Tenant::factory(),
            'cliente_id' => fn (array $attributes) => Cliente::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'marca_id' => fn (array $attributes) => Marca::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'patente' => strtoupper(fake()->unique()->bothify('???###')),
            'modelo' => fake()->randomElement($modelos),
            'anio' => fake()->numberBetween(2012, 2026),
            'color' => fake()->randomElement(['Blanco', 'Gris Plata', 'Negro', 'Azul', 'Rojo']),
            'medida_cubierta_habitual' => fake()->randomElement($medidas),
            'kilometraje_actual' => fake()->numberBetween(15000, 220000),
            'observaciones' => fake()->optional()->sentence(),
        ];
    }
}
