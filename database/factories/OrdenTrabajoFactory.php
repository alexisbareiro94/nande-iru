<?php

namespace Database\Factories;

use App\Models\Empleado;
use App\Models\Orden;
use App\Models\OrdenTrabajo;
use App\Models\Tenant;
use App\Models\Vehiculo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrdenTrabajo>
 */
class OrdenTrabajoFactory extends Factory
{
    protected $model = OrdenTrabajo::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'orden_id' => fn (array $attributes) => Orden::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'vehiculo_id' => fn (array $attributes) => Vehiculo::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'tecnico_principal_id' => fn (array $attributes) => Empleado::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'kilometraje_ingreso' => fake()->numberBetween(20000, 150000),
            'proximo_servicio_km' => null,
            'proximo_servicio_fecha' => null,
            'diagnostico_ingreso' => fake()->sentence(),
            'trabajo_realizado' => null,
            'valores_alineacion' => null,
            'fecha_ingreso' => now(),
            'fecha_finalizacion' => null,
        ];
    }
}
