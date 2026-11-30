<?php

namespace Database\Factories;

use App\Enums\MetodoPago;
use App\Enums\TipoLiquidacionSalario;
use App\Models\Empleado;
use App\Models\LiquidacionSalario;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LiquidacionSalario>
 */
class LiquidacionSalarioFactory extends Factory
{
    protected $model = LiquidacionSalario::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'empleado_id' => Empleado::factory(),
            'sesion_caja_id' => null,
            'periodo_anio' => (int) date('Y'),
            'periodo_mes' => (int) date('n'),
            'tipo' => TipoLiquidacionSalario::SueldoMensual,
            'fecha_pago' => fake()->date(),
            'monto' => fake()->randomElement([2800000, 3500000, 4200000, 5000000]),
            'metodo_pago' => MetodoPago::Transferencia,
            'observaciones' => fake()->optional()->sentence(),
            'created_by' => User::factory(),
        ];
    }
}
