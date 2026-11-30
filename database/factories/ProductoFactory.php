<?php

namespace Database\Factories;

use App\Enums\TasaIva;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Producto>
 */
class ProductoFactory extends Factory
{
    protected $model = Producto::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $medidas = ['175/70 R13', '185/65 R14', '195/65 R15', '205/55 R16', '225/45 R17', '265/70 R16', '295/80 R22.5'];
        $medida = fake()->randomElement($medidas);

        return [
            'tenant_id' => Tenant::factory(),
            'categoria_id' => fn (array $attributes) => Categoria::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'marca_id' => fn (array $attributes) => Marca::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'proveedor_habitual_id' => fn (array $attributes) => Proveedor::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'codigo_sku' => fake()->unique()->numerify('CUB-#####'),
            'nombre' => 'Cubierta '.$medida.' '.fake()->word(),
            'medida_cubierta' => $medida,
            'especificaciones' => [
                'indice_carga' => '91',
                'indice_velocidad' => 'V',
                'tipo_terreno' => 'H/T',
            ],
            'costo_unitario_actual' => fake()->numberBetween(250000, 750000),
            'precio_venta_sugerido' => fake()->numberBetween(380000, 1100000),
            'tasa_iva' => TasaIva::Iva10,
            'stock_actual' => 10,
            'stock_minimo' => 4,
            'activo' => true,
        ];
    }
}
