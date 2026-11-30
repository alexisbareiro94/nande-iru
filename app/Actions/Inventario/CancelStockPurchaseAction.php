<?php

namespace App\Actions\Inventario;

use App\Enums\TipoMovimientoStock;
use App\Models\Compra;
use App\Models\CompraItem;
use App\Models\MovimientoStock;
use App\Models\Producto;
use App\Models\Proveedor;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CancelStockPurchaseAction
{
    /**
     * Anula una factura de compra previamente registrada, validando la disponibilidad
     * de stock físico para cada ítem, revirtiendo el inventario y registrando el
     * contra-asiento inmutable en el Kardex.
     *
     * @throws DomainException
     */
    public function execute(int $tenantId, int $userId, Compra $compra, string $motivo): Compra
    {
        $cleanMotivo = trim($motivo);
        if ($cleanMotivo === '') {
            throw new DomainException('Debe ingresar un motivo para anular la factura de compra.');
        }

        return DB::transaction(function () use ($tenantId, $userId, $compra, $cleanMotivo): Compra {
            /** @var Compra|null $compraBloqueada */
            $compraBloqueada = Compra::where('tenant_id', $tenantId)
                ->where('id', $compra->id)
                ->lockForUpdate()
                ->first();

            if ($compraBloqueada === null) {
                throw new DomainException('La factura de compra seleccionada no existe en la empresa actual.');
            }

            if ($compraBloqueada->estado === 'anulada') {
                throw new DomainException("La factura de compra {$compraBloqueada->nro_factura_compra} ya se encuentra anulada.");
            }

            if ($compraBloqueada->isCredito() && ((float) $compraBloqueada->monto_pagado > 0 || $compraBloqueada->pagos()->exists())) {
                throw new DomainException(
                    "No es posible anular la factura de compra {$compraBloqueada->nro_factura_compra} porque ya registra pagos aplicados por Gs. ".number_format((float) $compraBloqueada->monto_pagado, 0, ',', '.').'. Primero debe anular los pagos asociados en Cuentas por Pagar.'
                );
            }

            // Cargar ítems de la compra
            $compraBloqueada->load('items');
            if ($compraBloqueada->items->isEmpty()) {
                throw new DomainException('La compra no posee ítems registrados para anular.');
            }

            // Agrupar cantidades totales requeridas por producto (evita inconsistencias si un producto se repite)
            /** @var array<int, float> $requiredReversions */
            $requiredReversions = [];
            /** @var CompraItem $item */
            foreach ($compraBloqueada->items as $item) {
                $pId = (int) $item->producto_id;
                $requiredReversions[$pId] = ($requiredReversions[$pId] ?? 0.0) + (float) $item->cantidad;
            }

            // Ordenar IDs de forma ascendente para evitar bloqueos mutuos (deadlocks)
            $productIds = array_keys($requiredReversions);
            sort($productIds);

            /** @var Collection<int, Producto> $products */
            $products = Producto::whereIn('id', $productIds)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // 1. Validar existencia y disponibilidad suficiente de stock para todos los productos
            foreach ($requiredReversions as $pId => $neededQty) {
                $producto = $products->get($pId);

                if ($producto === null) {
                    throw new DomainException("El producto con ID {$pId} ya no existe en el catálogo.");
                }

                $currentStock = (float) $producto->stock_actual;

                if ($currentStock < $neededQty) {
                    throw new DomainException(
                        "No es posible anular la compra: el producto '{$producto->nombre}' cuenta con un stock actual de {$currentStock}, inferior a las {$neededQty} unidades ingresadas en esta compra (parte del lote ya fue vendido, consumido o egresado)."
                    );
                }
            }

            // 2. Revertir stock en Producto y registrar contra-asiento en Kardex (MovimientoStock)
            foreach ($compraBloqueada->items as $item) {
                /** @var Producto $producto */
                $producto = $products->get($item->producto_id);
                $qty = (float) $item->cantidad;
                $costo = (float) $item->costo_unitario_compra;

                $oldStock = (float) $producto->stock_actual;
                $newStock = round($oldStock - $qty, 2);

                $producto->stock_actual = $newStock;
                $producto->save();

                // Registrar contra-asiento inmutable de anulación en Kardex
                MovimientoStock::create([
                    'tenant_id' => $tenantId,
                    'producto_id' => $producto->id,
                    'tipo' => TipoMovimientoStock::AnulacionCompra,
                    'cantidad' => $qty,
                    'stock_resultante' => $newStock,
                    'costo_unitario_momento' => $costo,
                    'origen_type' => Compra::class,
                    'origen_id' => $compraBloqueada->id,
                    'motivo' => "Anulación de Compra Factura {$compraBloqueada->nro_factura_compra}: {$cleanMotivo}",
                    'created_by' => $userId,
                    'created_at' => now(),
                ]);
            }

            // 3. Revertir saldo pendiente del proveedor si fue compra a crédito
            if ($compraBloqueada->condicion_compra === 'credito' && (float) $compraBloqueada->saldo_pendiente > 0) {
                $proveedor = Proveedor::where('id', $compraBloqueada->proveedor_id)
                    ->where('tenant_id', $tenantId)
                    ->lockForUpdate()
                    ->first();

                if ($proveedor !== null) {
                    $proveedor->saldo_pendiente_cache = max(0.0, round((float) $proveedor->saldo_pendiente_cache - (float) $compraBloqueada->saldo_pendiente, 2));
                    $proveedor->save();
                }
            }

            // 4. Actualizar estado y trazabilidad en la cabecera de la Compra
            $compraBloqueada->estado = 'anulada';
            $compraBloqueada->saldo_pendiente = 0.0;
            $compraBloqueada->anulado_by = $userId;
            $compraBloqueada->anulado_at = now();
            $compraBloqueada->anulacion_motivo = $cleanMotivo;
            $compraBloqueada->save();

            return $compraBloqueada->load(['proveedor', 'creator', 'anulador', 'items.producto']);
        });
    }
}
