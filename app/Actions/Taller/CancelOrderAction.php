<?php

namespace App\Actions\Taller;

use App\Actions\Inventario\RecordStockMovementAction;
use App\Enums\EstadoOperativoOrden;
use App\Enums\TipoItem;
use App\Enums\TipoMovimientoStock;
use App\Models\Orden;
use App\Models\OrdenItem;
use DomainException;
use Illuminate\Support\Facades\DB;

class CancelOrderAction
{
    public function __construct(
        protected RecordStockMovementAction $recordStockMovementAction
    ) {}

    public function execute(int $tenantId, int $userId, Orden $orden, string $motivo): Orden
    {
        if ($orden->tenant_id !== $tenantId) {
            throw new DomainException('La orden no pertenece a la empresa actual.');
        }

        if ($orden->estado_operativo === EstadoOperativoOrden::Anulada) {
            throw new DomainException('La orden ya se encuentra anulada.');
        }

        if ($orden->estado_operativo === EstadoOperativoOrden::Completada) {
            throw new DomainException('No se puede anular directamente una orden completada con cobro asentado.');
        }

        return DB::transaction(function () use ($tenantId, $userId, $orden, $motivo): Orden {
            // Si ya estaba finalizada en taller, revertir el egreso de stock
            if ($orden->estado_operativo === EstadoOperativoOrden::FinalizadaTaller) {
                /** @var OrdenItem $item */
                foreach ($orden->items as $item) {
                    if ($item->tipo_item === TipoItem::Producto && $item->producto_id !== null) {
                        $this->recordStockMovementAction->execute($tenantId, $userId, [
                            'producto_id' => $item->producto_id,
                            'tipo' => TipoMovimientoStock::AnulacionVenta,
                            'cantidad' => (float) $item->cantidad,
                            'origen_type' => Orden::class,
                            'origen_id' => $orden->id,
                            'motivo' => "Reversión por anulación de Orden #{$orden->numero_orden}: {$motivo}",
                        ]);
                    }
                }
            }

            $orden->estado_operativo = EstadoOperativoOrden::Anulada;
            $orden->cliente_facturacion_id = null;
            $orden->acumulado_facturacion_at = null;
            $orden->anulacion_motivo = trim($motivo);
            $orden->anulado_by = $userId;
            $orden->anulado_at = now();
            $orden->save();

            return $orden;
        });
    }
}
