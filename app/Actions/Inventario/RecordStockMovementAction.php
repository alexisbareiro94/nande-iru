<?php

namespace App\Actions\Inventario;

use App\Enums\TipoMovimientoStock;
use App\Models\MovimientoStock;
use App\Models\Producto;
use DomainException;
use Illuminate\Support\Facades\DB;

class RecordStockMovementAction
{
    /**
     * Registra un movimiento atómico de inventario en el Kardex y actualiza el stock físico del producto.
     *
     * @param array{
     *     producto_id: int,
     *     tipo: TipoMovimientoStock|string,
     *     cantidad: float|int,
     *     origen_type?: ?string,
     *     origen_id?: ?int,
     *     motivo?: ?string
     * } $data
     */
    public function execute(int $tenantId, int $userId, array $data): MovimientoStock
    {
        $qty = (float) $data['cantidad'];
        if ($qty <= 0) {
            throw new DomainException('La cantidad del movimiento de inventario debe ser mayor a 0.');
        }

        $tipo = $data['tipo'] instanceof TipoMovimientoStock
            ? $data['tipo']
            : TipoMovimientoStock::tryFrom((string) $data['tipo']);

        if ($tipo === null) {
            throw new DomainException('El tipo de movimiento de stock no es válido.');
        }

        return DB::transaction(function () use ($tenantId, $userId, $data, $qty, $tipo): MovimientoStock {
            /** @var Producto|null $producto */
            $producto = Producto::where('id', $data['producto_id'])
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();

            if ($producto === null) {
                throw new DomainException('El producto seleccionado para el movimiento de inventario no existe.');
            }

            $oldStock = (float) $producto->stock_actual;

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
                'origen_type' => $data['origen_type'] ?? null,
                'origen_id' => $data['origen_id'] ?? null,
                'motivo' => isset($data['motivo']) ? trim((string) $data['motivo']) : null,
                'created_by' => $userId,
                'created_at' => now(),
            ]);
        });
    }
}
