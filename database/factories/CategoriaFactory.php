<?php

namespace Database\Factories;

use App\Enums\TipoCategoria;
use App\Models\Categoria;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Categoria>
 */
class CategoriaFactory extends Factory
{
    protected $model = Categoria::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'nombre' => fake()->unique()->words(2, true),
            'tipo' => fake()->randomElement(TipoCategoria::cases()),
        ];
    }
}
