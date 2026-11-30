<?php

namespace Database\Factories;

use App\Enums\TasaIva;
use App\Models\Compra;
use App\Models\CompraItem;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompraItem>
 */
class CompraItemFactory extends Factory
{
    protected $model = CompraItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $cantidad = 4;
        $costoUnitario = 350000;

        return [
            'compra_id' => Compra::factory(),
            'producto_id' => Producto::factory(),
            'cantidad' => $cantidad,
            'costo_unitario_compra' => $costoUnitario,
            'tasa_iva' => TasaIva::Iva10,
            'subtotal' => $cantidad * $costoUnitario,
        ];
    }
}
