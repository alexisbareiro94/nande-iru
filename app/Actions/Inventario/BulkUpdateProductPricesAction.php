<?php

namespace App\Actions\Inventario;

use App\Models\Producto;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

class BulkUpdateProductPricesAction
{
    /**
     * Actualiza masivamente costo y precio de venta de los productos seleccionados,
     * disparando la auditoría Eloquent por cada registro modificado.
     *
     * @param  list<array{
     *     producto_id: int,
     *     costo_unitario_actual: float|int,
     *     precio_venta_sugerido: float|int
     * }>  $items
     * @param  array{
     *     proveedor_id?: int|null,
     *     cotizacion_dolar?: float|null,
     *     modo_margen?: string|null,
     *     margen_porcentaje?: float|null,
     *     redondeo_gs?: int|null
     * }  $preferences
     * @return array{
     *     actualizados: int,
     *     productos: list<array{
     *         id: int,
     *         costo_unitario_actual: float,
     *         precio_venta_sugerido: float
     *     }>
     * }
     */
    public function execute(Tenant $tenant, array $items, array $preferences = []): array
    {
        return DB::transaction(function () use ($tenant, $items, $preferences): array {
            $this->syncPreferencesIfProvided($tenant, $preferences);

            $productIds = array_map(
                static fn (array $item): int => (int) $item['producto_id'],
                $items
            );

            $productosById = Producto::query()
                ->where('tenant_id', $tenant->id)
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $updatedCount = 0;
            $updatedProducts = [];

            foreach ($items as $item) {
                $productoId = (int) $item['producto_id'];
                $producto = $productosById->get($productoId);

                if (! $producto instanceof Producto) {
                    continue;
                }

                $nuevoCosto = (float) $item['costo_unitario_actual'];
                $nuevoPrecioVenta = (float) $item['precio_venta_sugerido'];

                $producto->update([
                    'costo_unitario_actual' => $nuevoCosto,
                    'precio_venta_sugerido' => $nuevoPrecioVenta,
                ]);

                $updatedCount++;
                $updatedProducts[] = [
                    'id' => $producto->id,
                    'costo_unitario_actual' => (float) $producto->costo_unitario_actual,
                    'precio_venta_sugerido' => (float) $producto->precio_venta_sugerido,
                ];
            }

            return [
                'actualizados' => $updatedCount,
                'productos' => $updatedProducts,
            ];
        });
    }

    /**
     * @param  array{
     *     proveedor_id?: int|null,
     *     cotizacion_dolar?: float|null,
     *     modo_margen?: string|null,
     *     margen_porcentaje?: float|null,
     *     redondeo_gs?: int|null
     * }  $preferences
     */
    private function syncPreferencesIfProvided(Tenant $tenant, array $preferences): void
    {
        $rawConfig = $tenant->getAttribute('configuracion');
        $config = is_array($rawConfig) ? $rawConfig : [];
        $changed = false;

        if (isset($preferences['cotizacion_dolar']) && (float) $preferences['cotizacion_dolar'] > 0) {
            $config['precios_cotizacion_dolar'] = (float) $preferences['cotizacion_dolar'];
            $config['precios_cotizacion_actualizada_at'] = now()->toIso8601String();
            $changed = true;
        }

        if (isset($preferences['modo_margen']) && $preferences['modo_margen'] !== '') {
            $config['precios_modo_margen'] = $preferences['modo_margen'];
            $changed = true;
        }

        if (isset($preferences['margen_porcentaje'])) {
            $config['precios_margen_porcentaje'] = (float) $preferences['margen_porcentaje'];
            $changed = true;
        }

        if (isset($preferences['redondeo_gs'])) {
            $config['precios_redondeo_gs'] = (int) $preferences['redondeo_gs'];
            $changed = true;
        }

        if (isset($preferences['proveedor_id']) && (int) $preferences['proveedor_id'] > 0) {
            $config['precios_ultimo_proveedor_id'] = (int) $preferences['proveedor_id'];
            $changed = true;
        }

        if ($changed) {
            $tenant->update(['configuracion' => $config]);
        }
    }
}
