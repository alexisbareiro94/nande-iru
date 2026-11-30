<?php

namespace Database\Factories;

use App\Enums\MetodoPago;
use App\Models\MovimientoCaja;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MovimientoCaja>
 */
class MovimientoCajaFactory extends Factory
{
    protected $model = MovimientoCaja::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'sesion_caja_id' => fn (array $attributes) => SesionCaja::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'tipo' => 'ingreso',
            'categoria_movimiento' => 'cobro_orden',
            'metodo_pago' => MetodoPago::Efectivo,
            'monto' => 50000,
            'concepto' => fake()->sentence(),
            'origen_type' => null,
            'origen_id' => null,
            'created_by' => fn (array $attributes) => User::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'created_at' => now(),
        ];
    }
}
