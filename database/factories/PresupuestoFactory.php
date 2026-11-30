<?php

namespace Database\Factories;

use App\Enums\EstadoPresupuesto;
use App\Models\Cliente;
use App\Models\Presupuesto;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Presupuesto>
 */
class PresupuestoFactory extends Factory
{
    protected $model = Presupuesto::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'numero_presupuesto' => 'COT-'.date('Ym').'-'.fake()->unique()->numerify('####'),
            'cliente_id' => fn (array $attributes) => Cliente::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'nombre_cliente' => null,
            'telefono_cliente' => null,
            'email_cliente' => null,
            'vehiculo_id' => fn (array $attributes) => Vehiculo::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
                'cliente_id' => $attributes['cliente_id'],
            ])->id,
            'vehiculo_info' => null,
            'vendedor_id' => null,
            'created_by' => fn (array $attributes) => User::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'fecha_emision' => now()->startOfDay(),
            'dias_validez' => 15,
            'fecha_vencimiento' => now()->startOfDay()->addDays(15),
            'estado' => EstadoPresupuesto::Emitido,
            'orden_id' => null,
            'subtotal_bruto' => 0,
            'descuento_total' => 0,
            'total_gravado_10' => 0,
            'total_iva_10' => 0,
            'total_gravado_5' => 0,
            'total_iva_5' => 0,
            'total_exento' => 0,
            'total_neto_sin_iva' => 0,
            'total_general' => 0,
            'observaciones' => fake()->sentence(),
            'converted_at' => null,
            'converted_by' => null,
        ];
    }
}
