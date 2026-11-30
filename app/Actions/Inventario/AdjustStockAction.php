<?php

namespace App\Actions\Inventario;

use App\Enums\TipoMovimientoStock;
use App\Models\MovimientoStock;
use App\Models\Producto;
use DomainException;
use Illuminate\Support\Facades\DB;

class AdjustStockAction
{
    /**
     * @param array{
     *     producto_id: int,
     *     tipo: string,
     *     cantidad: float|int,
     *     motivo: string
     * } $data
     */
    public function execute(int $tenantId, int $userId, array $data): MovimientoStock
    {
        $qty = (float) $data['cantidad'];
        if ($qty <= 0) {
            throw new DomainException('La cantidad del ajuste debe ser mayor a 0.');
        }

        $tipo = TipoMovimientoStock::tryFrom($data['tipo']);
        if ($tipo === null || ! in_array($tipo, [TipoMovimientoStock::AjustePositivo, TipoMovimientoStock::AjusteNegativo, TipoMovimientoStock::ConsumoInterno], true)) {
            throw new DomainException('El tipo de ajuste de inventario no es válido.');
        }

        return DB::transaction(function () use ($tenantId, $userId, $data, $qty, $tipo): MovimientoStock {
            /** @var Producto|null $producto */
            $producto = Producto::where('id', $data['producto_id'])
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();

            if ($producto === null) {
                throw new DomainException('El producto seleccionado no existe.');
            }

            $oldStock = (float) $producto->stock_actual;

            if (! $tipo->esEntrada() && $oldStock < $qty) {
                throw new DomainException("Stock insuficiente para el ajuste negativo. Stock actual: {$oldStock}, cantidad solicitada: {$qty}.");
            }

            $newStock = $tipo->esEntrada()
                ? round($oldStock + $qty, 2)
                : round($oldStock - $qty, 2);

            $producto->stock_actual = $newStock;
            $producto->save();

            return MovimientoStock::create([
                'tenant_id' => $tenantId,
                'producto_id' => $producto->id,
                'tipo' => $tipo,
                'cantidad' => $qty,
                'stock_resultante' => $newStock,
                'costo_unitario_momento' => (float) $producto->costo_unitario_actual,
                'origen_type' => null,
                'origen_id' => null,
                'motivo' => trim($data['motivo']),
                'created_by' => $userId,
                'created_at' => now(),
            ]);
        });
    }
}
