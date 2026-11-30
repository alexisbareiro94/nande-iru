<?php

namespace Database\Factories;

use App\Enums\TasaIva;
use App\Enums\TipoItem;
use App\Models\Presupuesto;
use App\Models\PresupuestoItem;
use App\Models\Producto;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PresupuestoItem>
 */
class PresupuestoItemFactory extends Factory
{
    protected $model = PresupuestoItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'presupuesto_id' => fn (array $attributes) => Presupuesto::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'tipo_item' => TipoItem::Producto,
            'producto_id' => fn (array $attributes) => Producto::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'catalogo_servicio_id' => null,
            'descripcion' => fake()->sentence(3),
            'cantidad' => 2,
            'precio_unitario_con_iva' => 550000,
            'descuento_monto' => 0,
            'precio_final_unitario' => 550000,
            'tasa_iva' => TasaIva::Iva10,
            'subtotal_bruto' => 1100000,
            'subtotal_iva' => 100000,
            'subtotal_neto_sin_iva' => 1000000,
        ];
    }
}
