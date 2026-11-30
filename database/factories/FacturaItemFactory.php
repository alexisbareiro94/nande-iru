<?php

namespace Database\Factories;

use App\Enums\TasaIva;
use App\Models\Factura;
use App\Models\FacturaItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacturaItem>
 */
class FacturaItemFactory extends Factory
{
    protected $model = FacturaItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'factura_id' => Factura::factory(),
            'orden_item_id' => null,
            'descripcion' => fake()->words(3, true),
            'cantidad' => 1,
            'precio_unitario' => 110000,
            'tasa_iva' => TasaIva::Iva10,
            'monto_exento' => 0,
            'monto_gravado_5' => 0,
            'monto_gravado_10' => 110000,
            'subtotal' => 110000,
        ];
    }
}
