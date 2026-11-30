<?php

namespace Database\Factories;

use App\Models\Cobro;
use App\Models\CobroImputacion;
use App\Models\Orden;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CobroImputacion>
 */
class CobroImputacionFactory extends Factory
{
    protected $model = CobroImputacion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'cobro_id' => fn (array $attributes) => Cobro::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'orden_id' => fn (array $attributes) => Orden::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'factura_id' => null,
            'monto_imputado' => 100000,
            'created_at' => now(),
        ];
    }
}
