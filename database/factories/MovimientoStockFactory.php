<?php

namespace Database\Factories;

use App\Enums\TipoMovimientoStock;
use App\Models\MovimientoStock;
use App\Models\Producto;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MovimientoStock>
 */
class MovimientoStockFactory extends Factory
{
    protected $model = MovimientoStock::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'producto_id' => fn (array $attributes) => Producto::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'tipo' => TipoMovimientoStock::Compra,
            'cantidad' => 4,
            'stock_resultante' => 14,
            'costo_unitario_momento' => 350000,
            'origen_type' => null,
            'origen_id' => null,
            'motivo' => 'Entrada de mercadería',
            'created_by' => fn (array $attributes) => User::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'created_at' => now(),
        ];
    }
}
