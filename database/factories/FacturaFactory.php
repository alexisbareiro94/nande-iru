<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Factura;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Factura>
 */
class FacturaFactory extends Factory
{
    protected $model = Factura::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'cliente_id' => fn (array $attributes) => Cliente::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'timbrado' => '12345678',
            'establecimiento' => '001',
            'punto_expedicion' => '001',
            'numero_factura' => fake()->unique()->numerify('000####'),
            'fecha_emision' => now()->toDateString(),
            'condicion_venta' => 'credito',
            'razon_social_impresa' => fake()->company(),
            'ruc_ci_impreso' => fake()->numerify('#######-#'),
            'total_gravado_10' => 100000,
            'total_iva_10' => 10000,
            'total_gravado_5' => 0,
            'total_iva_5' => 0,
            'total_exento' => 0,
            'total_iva' => 10000,
            'total_factura' => 110000,
            'estado' => 'emitida',
            'created_by' => fn (array $attributes) => User::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
        ];
    }
}
