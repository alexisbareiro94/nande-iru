<?php

namespace Database\Factories;

use App\Enums\EtapaFotoOrden;
use App\Models\ArchivoAdjunto;
use App\Models\OrdenTrabajo;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArchivoAdjunto>
 */
class ArchivoAdjuntoFactory extends Factory
{
    protected $model = ArchivoAdjunto::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'adjuntable_type' => OrdenTrabajo::class,
            'adjuntable_id' => fn (array $attributes) => OrdenTrabajo::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'categoria_archivo' => fake()->randomElement([EtapaFotoOrden::Ingreso->value, EtapaFotoOrden::Proceso->value, EtapaFotoOrden::Egreso->value]),
            'ruta_storage' => 'adjuntos/test/'.fake()->uuid().'.jpg',
            'nombre_original' => 'evidencia_'.fake()->word().'.jpg',
            'mime_type' => 'image/jpeg',
            'peso_bytes' => fake()->numberBetween(50000, 2000000),
            'created_by' => fn (array $attributes) => User::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'created_at' => now(),
        ];
    }
}
