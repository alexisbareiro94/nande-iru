<?php

namespace Database\Factories;

use App\Enums\EstadoSesionCaja;
use App\Models\Caja;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SesionCaja>
 */
class SesionCajaFactory extends Factory
{
    protected $model = SesionCaja::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'caja_id' => fn (array $attributes) => Caja::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'cajero_user_id' => fn (array $attributes) => User::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'fecha_apertura' => now(),
            'fecha_cierre' => null,
            'monto_apertura_efectivo' => 200000,
            'total_ingresos_efectivo' => 0,
            'total_ingresos_otros' => 0,
            'total_egresos_efectivo' => 0,
            'saldo_esperado_efectivo' => 200000,
            'saldo_declarado_cierre' => null,
            'diferencia_arqueo' => null,
            'estado' => EstadoSesionCaja::Abierta,
            'observaciones' => null,
        ];
    }

    public function cerrada(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => EstadoSesionCaja::Cerrada,
            'fecha_cierre' => now(),
            'saldo_declarado_cierre' => $attributes['saldo_esperado_efectivo'] ?? 200000,
            'diferencia_arqueo' => 0,
        ]);
    }
}
