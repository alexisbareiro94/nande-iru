<?php

namespace App\Actions\Inventario;

use App\Enums\TipoMovimientoStock;
use App\Models\Compra;
use App\Models\MovimientoStock;
use App\Models\Producto;
use App\Models\Proveedor;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class RecordStockPurchaseAction
{
    /**
     * @param array{
     *     proveedor_id: int<0, max>,
     *     nro_factura_compra: string,
     *     fecha_compra: string,
     *     fecha_vencimiento?: ?string,
     *     condicion_compra?: string,
     *     items: list<array{
     *         producto_id: int<0, max>,
     *         cantidad: float|int,
     *         costo_unitario_compra: float|int,
     *         tasa_iva?: int
     *     }>
     * } $data
     */
    public function execute(int $tenantId, int $userId, array $data): Compra
    {
        if (empty($data['items'])) {
            throw new DomainException('La compra debe contener al menos un producto.');
        }

        return DB::transaction(function () use ($tenantId, $userId, $data): Compra {
            /** @var Proveedor|null $proveedor */
            $proveedor = Proveedor::where('id', $data['proveedor_id'])
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();

            if ($proveedor === null) {
                throw new DomainException('El proveedor seleccionado no existe en su empresa.');
            }

            // Sort product IDs in ascending order to prevent deadlocks
            $productIds = collect($data['items'])
                ->pluck('producto_id')
                ->unique()
                ->sort()
                ->values()
                ->all();

            /** @var Collection<int, Producto> $products */
            $products = Producto::whereIn('id', $productIds)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($productIds as $pId) {
                if (! $products->has($pId)) {
                    throw new DomainException("El producto con ID {$pId} no existe en el catálogo de su empresa.");
                }
            }

            // Totals calculation
            $total = 0.0;
            $totalIva = 0.0;

            foreach ($data['items'] as $item) {
                $qty = (float) $item['cantidad'];
                $costo = (float) $item['costo_unitario_compra'];

                if ($qty <= 0) {
                    throw new DomainException('La cantidad de cada ítem de compra debe ser mayor a 0.');
                }
                if ($costo < 0) {
                    throw new DomainException('El costo unitario de compra no puede ser negativo.');
                }

                $lineTotal = round($qty * $costo, 2);
                $tasa = (int) ($item['tasa_iva'] ?? 10);
                $lineIva = match ($tasa) {
                    10 => round($lineTotal / 11, 2),
                    5 => round($lineTotal / 21, 2),
                    default => 0.0,
                };

                $total += $lineTotal;
                $totalIva += $lineIva;
            }

            $subtotalNeto = round($total - $totalIva, 2);

            $condicion = $data['condicion_compra'] ?? 'contado';
            $isCredito = $condicion === 'credito';

            $diasCredito = (int) ($proveedor->dias_credito_habitual ?: 30);
            $fechaVencimiento = $isCredito
                ? ($data['fecha_vencimiento'] ?? Carbon::parse($data['fecha_compra'])->addDays($diasCredito)->toDateString())
                : null;

            $montoPagado = $isCredito ? 0.0 : $total;
            $saldoPendiente = $isCredito ? $total : 0.0;
            $estadoPago = $isCredito ? 'pendiente' : 'pagado';

            $compra = Compra::create([
                'tenant_id' => $tenantId,
                'proveedor_id' => $data['proveedor_id'],
                'nro_factura_compra' => trim($data['nro_factura_compra']),
                'fecha_compra' => $data['fecha_compra'],
                'fecha_vencimiento' => $fechaVencimiento,
                'condicion_compra' => $condicion,
                'estado_pago' => $estadoPago,
                'subtotal_neto' => $subtotalNeto,
                'monto_iva' => $totalIva,
                'total' => $total,
                'monto_pagado' => $montoPagado,
                'saldo_pendiente' => $saldoPendiente,
                'estado' => 'registrada',
                'created_by' => $userId,
            ]);

            if ($isCredito) {
                $proveedor->saldo_pendiente_cache = round((float) $proveedor->saldo_pendiente_cache + $total, 2);
                $proveedor->save();
            }

            foreach ($data['items'] as $item) {
                /** @var Producto $producto */
                $producto = $products->get($item['producto_id']);
                $qty = (float) $item['cantidad'];
                $costo = (float) $item['costo_unitario_compra'];
                $lineTotal = round($qty * $costo, 2);
                $tasa = (int) ($item['tasa_iva'] ?? 10);

                $compra->items()->create([
                    'producto_id' => $producto->id,
                    'cantidad' => $qty,
                    'costo_unitario_compra' => $costo,
                    'tasa_iva' => $tasa,
                    'subtotal' => $lineTotal,
                ]);

                $oldStock = (float) $producto->stock_actual;
                $newStock = round($oldStock + $qty, 2);

                // Update product: update stock and current replacement cost
                $producto->stock_actual = $newStock;
                $producto->costo_unitario_actual = $costo;
                if ($producto->proveedor_habitual_id === null) {
                    $producto->proveedor_habitual_id = $data['proveedor_id'];
                }
                $producto->save();

                // Immutable Kardex Movement entry
                MovimientoStock::create([
                    'tenant_id' => $tenantId,
                    'producto_id' => $producto->id,
                    'tipo' => TipoMovimientoStock::Compra,
                    'cantidad' => $qty,
                    'stock_resultante' => $newStock,
                    'costo_unitario_momento' => $costo,
                    'origen_type' => Compra::class,
                    'origen_id' => $compra->id,
                    'motivo' => "Compra según Factura {$compra->nro_factura_compra}",
                    'created_by' => $userId,
                    'created_at' => now(),
                ]);
            }

            return $compra->load(['items.producto', 'proveedor', 'creator']);
        });
    }
}
