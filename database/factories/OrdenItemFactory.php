<?php

namespace Database\Factories;

use App\Enums\TasaIva;
use App\Enums\TipoItem;
use App\Models\CatalogoServicio;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\Producto;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrdenItem>
 */
class OrdenItemFactory extends Factory
{
    protected $model = OrdenItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $esProducto = fake()->boolean();

        return [
            'tenant_id' => Tenant::factory(),
            'orden_id' => fn (array $attributes) => Orden::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'tipo_item' => $esProducto ? TipoItem::Producto : TipoItem::Servicio,
            'producto_id' => $esProducto
                ? fn (array $attributes) => Producto::factory()->create(['tenant_id' => $attributes['tenant_id']])->id
                : null,
            'catalogo_servicio_id' => ! $esProducto
                ? fn (array $attributes) => CatalogoServicio::factory()->create(['tenant_id' => $attributes['tenant_id']])->id
                : null,
            'tecnico_ejecutor_id' => null,
            'descripcion_historica' => fake()->words(3, true),
            'cantidad' => 1,
            'precio_unitario_con_iva' => 110000,
            'descuento_monto' => 0,
            'precio_final_unitario' => 110000,
            'costo_unitario_historico' => 70000,
            'tasa_iva' => TasaIva::Iva10,
            'subtotal_bruto' => 110000,
            'subtotal_iva' => 10000,
            'subtotal_neto_sin_iva' => 100000,
            'costo_total_historico' => 70000,
            'utilidad_bruta_con_iva' => 40000,
            'utilidad_bruta_sin_iva' => 30000,
        ];
    }

    public function producto(?int $productoId = null): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo_item' => TipoItem::Producto,
            'producto_id' => $productoId ?? Producto::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'catalogo_servicio_id' => null,
        ]);
    }

    public function servicio(?int $catalogoServicioId = null): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo_item' => TipoItem::Servicio,
            'producto_id' => null,
            'catalogo_servicio_id' => $catalogoServicioId ?? CatalogoServicio::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
        ]);
    }
}
