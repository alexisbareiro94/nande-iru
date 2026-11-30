<?php

namespace App\Actions\Inventario;

use App\Models\Producto;
use Illuminate\Support\Facades\DB;

class UpdateProductoAction
{
    /**
     * @param array{
     *     nombre: string,
     *     categoria_id?: int|null,
     *     marca_id?: int|null,
     *     proveedor_habitual_id?: int|null,
     *     codigo_sku?: string|null,
     *     medida_cubierta?: string|null,
     *     costo_unitario_actual?: float|int,
     *     precio_venta_sugerido: float|int,
     *     tasa_iva?: int,
     *     stock_minimo?: float|int,
     *     especificaciones?: array<string, mixed>|null,
     *     activo?: bool
     * } $data
     */
    public function execute(Producto $producto, array $data): Producto
    {
        return DB::transaction(function () use ($producto, $data): Producto {
            $updateData = [
                'nombre' => trim($data['nombre']),
                'categoria_id' => $data['categoria_id'] ?? null,
                'marca_id' => $data['marca_id'] ?? null,
                'proveedor_habitual_id' => $data['proveedor_habitual_id'] ?? null,
                'codigo_sku' => ! empty($data['codigo_sku']) ? trim($data['codigo_sku']) : null,
                'medida_cubierta' => ! empty($data['medida_cubierta']) ? trim($data['medida_cubierta']) : null,
                'precio_venta_sugerido' => (float) $data['precio_venta_sugerido'],
                'tasa_iva' => $data['tasa_iva'] ?? 10,
                'stock_minimo' => isset($data['stock_minimo']) ? (float) $data['stock_minimo'] : 0.0,
                'activo' => $data['activo'] ?? true,
            ];

            if (isset($data['costo_unitario_actual'])) {
                $updateData['costo_unitario_actual'] = (float) $data['costo_unitario_actual'];
            }

            if (array_key_exists('especificaciones', $data)) {
                $updateData['especificaciones'] = $data['especificaciones'];
            }

            $producto->update($updateData);

            return $producto->fresh() ?? $producto;
        });
    }
}
