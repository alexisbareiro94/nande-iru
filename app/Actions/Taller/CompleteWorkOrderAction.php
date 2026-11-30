<?php

namespace App\Actions\Taller;

use App\Actions\Inventario\RecordStockMovementAction;
use App\Enums\EstadoOperativoOrden;
use App\Enums\TipoItem;
use App\Enums\TipoMovimientoStock;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\OrdenTrabajo;
use App\Services\IvaCalculatorService;
use DomainException;
use Illuminate\Support\Facades\DB;

class CompleteWorkOrderAction
{
    public function __construct(
        protected RecordStockMovementAction $recordStockMovementAction,
        protected IvaCalculatorService $ivaCalculator
    ) {}

    /**
     * Finaliza la orden de trabajo en pista, descuenta stock físico en Kardex y la publica en bandeja de Caja.
     *
     * @param array{
     *     trabajo_realizado?: ?string,
     *     proximo_servicio_km?: ?int,
     *     proximo_servicio_fecha?: ?string,
     *     valores_alineacion?: ?array<string, mixed>
     * } $data
     */
    public function execute(int $tenantId, int $userId, Orden $orden, array $data = []): Orden
    {
        if ($orden->tenant_id !== $tenantId) {
            throw new DomainException('La orden no pertenece a la empresa actual.');
        }

        if ($orden->estado_operativo !== EstadoOperativoOrden::EnProceso) {
            throw new DomainException('Solo se pueden finalizar órdenes de taller que se encuentren en proceso.');
        }

        return DB::transaction(function () use ($tenantId, $userId, $orden, $data): Orden {
            $items = $orden->items()->get();

            if ($items->isEmpty()) {
                throw new DomainException('No se puede finalizar una orden de trabajo sin ítems de productos o servicios.');
            }

            // 1. Descuento automático de stock físico en Kardex para todos los productos de la orden
            /** @var OrdenItem $item */
            foreach ($items as $item) {
                if ($item->tipo_item === TipoItem::Producto && $item->producto_id !== null) {
                    $this->recordStockMovementAction->execute($tenantId, $userId, [
                        'producto_id' => $item->producto_id,
                        'tipo' => TipoMovimientoStock::EgresoTaller,
                        'cantidad' => (float) $item->cantidad,
                        'origen_type' => Orden::class,
                        'origen_id' => $orden->id,
                        'motivo' => "Consumo en Orden #{$orden->numero_orden} ({$item->descripcion_historica})",
                    ]);
                }
            }

            // 2. Actualizar metadatos de la OrdenTrabajo
            /** @var OrdenTrabajo|null $ot */
            $ot = $orden->ordenTrabajo;
            if ($ot) {
                $otData = [
                    'fecha_finalizacion' => now(),
                ];

                if (array_key_exists('trabajo_realizado', $data) && $data['trabajo_realizado'] !== null) {
                    $otData['trabajo_realizado'] = trim((string) $data['trabajo_realizado']);
                }

                if (array_key_exists('proximo_servicio_km', $data) && $data['proximo_servicio_km'] !== null) {
                    $otData['proximo_servicio_km'] = (int) $data['proximo_servicio_km'];
                }

                if (array_key_exists('proximo_servicio_fecha', $data) && $data['proximo_servicio_fecha'] !== null) {
                    $otData['proximo_servicio_fecha'] = $data['proximo_servicio_fecha'];
                }

                if (array_key_exists('valores_alineacion', $data) && $data['valores_alineacion'] !== null) {
                    $otData['valores_alineacion'] = $data['valores_alineacion'];
                }

                $ot->update($otData);
            }

            // 3. Cambiar estado operativo a 'finalizada_taller' (pasa a bandeja de Caja)
            $orden->estado_operativo = EstadoOperativoOrden::FinalizadaTaller;
            $orden->save();

            $this->ivaCalculator->recalculateOrderTotals($orden);

            return $orden->load(['ordenTrabajo', 'items.producto', 'items.servicio', 'cliente', 'vehiculo']);
        });
    }
}
