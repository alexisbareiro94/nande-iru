<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cobro>
 */
class CobroFactory extends Factory
{
    protected $model = Cobro::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'sesion_caja_id' => fn (array $attributes) => SesionCaja::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'cliente_id' => fn (array $attributes) => Cliente::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'numero_recibo' => 'REC-'.date('Ym').'-'.fake()->unique()->numerify('####'),
            'fecha_cobro' => now(),
            'monto_total_cobrado' => 100000,
            'estado' => 'confirmado',
            'observaciones' => null,
            'created_by' => fn (array $attributes) => User::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
        ];
    }
}
