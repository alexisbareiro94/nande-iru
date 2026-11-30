<?php

namespace Database\Factories;

use App\Models\Factura;
use App\Models\FacturaOrden;
use App\Models\Orden;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacturaOrden>
 */
class FacturaOrdenFactory extends Factory
{
    protected $model = FacturaOrden::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'factura_id' => fn (array $attributes) => Factura::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'orden_id' => fn (array $attributes) => Orden::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'monto_facturado' => 110000,
            'created_at' => now(),
        ];
    }
}
