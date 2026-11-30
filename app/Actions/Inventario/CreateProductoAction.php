<?php

namespace App\Actions\Inventario;

use App\Enums\TipoMovimientoStock;
use App\Models\MovimientoStock;
use App\Models\Producto;
use Illuminate\Support\Facades\DB;

class CreateProductoAction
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
     *     stock_inicial?: float|int,
     *     especificaciones?: array<string, mixed>|null,
     *     activo?: bool
     * } $data
     */
    public function execute(int $tenantId, int $userId, array $data): Producto
    {
        return DB::transaction(function () use ($tenantId, $userId, $data): Producto {
            $stockInicial = isset($data['stock_inicial']) ? (float) $data['stock_inicial'] : 0.0;
            $costoUnitario = isset($data['costo_unitario_actual']) ? (float) $data['costo_unitario_actual'] : 0.0;

            $producto = Producto::create([
                'tenant_id' => $tenantId,
                'categoria_id' => $data['categoria_id'] ?? null,
                'marca_id' => $data['marca_id'] ?? null,
                'proveedor_habitual_id' => $data['proveedor_habitual_id'] ?? null,
                'codigo_sku' => ! empty($data['codigo_sku']) ? trim($data['codigo_sku']) : null,
                'nombre' => trim($data['nombre']),
                'medida_cubierta' => ! empty($data['medida_cubierta']) ? trim($data['medida_cubierta']) : null,
                'especificaciones' => $data['especificaciones'] ?? null,
                'costo_unitario_actual' => $costoUnitario,
                'precio_venta_sugerido' => (float) $data['precio_venta_sugerido'],
                'tasa_iva' => $data['tasa_iva'] ?? 10,
                'stock_actual' => $stockInicial,
                'stock_minimo' => isset($data['stock_minimo']) ? (float) $data['stock_minimo'] : 0.0,
                'activo' => $data['activo'] ?? true,
            ]);

            if ($stockInicial > 0) {
                MovimientoStock::create([
                    'tenant_id' => $tenantId,
                    'producto_id' => $producto->id,
                    'tipo' => TipoMovimientoStock::AjustePositivo,
                    'cantidad' => $stockInicial,
                    'stock_resultante' => $stockInicial,
                    'costo_unitario_momento' => $costoUnitario,
                    'origen_type' => Producto::class,
                    'origen_id' => $producto->id,
                    'motivo' => 'Inventario inicial de apertura de producto',
                    'created_by' => $userId,
                    'created_at' => now(),
                ]);
            }

            return $producto;
        });
    }
}
