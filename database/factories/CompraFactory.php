<?php

namespace Database\Factories;

use App\Models\Compra;
use App\Models\Proveedor;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Compra>
 */
class CompraFactory extends Factory
{
    protected $model = Compra::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'proveedor_id' => fn (array $attributes) => Proveedor::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'nro_factura_compra' => fake()->numerify('001-001-#######'),
            'fecha_compra' => fake()->date(),
            'condicion_compra' => 'contado',
            'subtotal_neto' => 1000000,
            'monto_iva' => 100000,
            'total' => 1100000,
            'estado' => 'registrada',
            'created_by' => fn (array $attributes) => User::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
        ];
    }
}
