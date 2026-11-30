<?php

namespace App\Actions\Taller;

use App\Enums\TasaIva;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Services\IvaCalculatorService;
use DomainException;
use Illuminate\Support\Facades\DB;

class UpdateOrdenItemAction
{
    public function __construct(
        protected IvaCalculatorService $ivaCalculator
    ) {}

    /**
     * @param array{
     *     cantidad?: float|int,
     *     precio_unitario_con_iva?: float|int,
     *     descuento_monto?: float|int,
     *     tecnico_ejecutor_id?: ?int
     * } $data
     */
    public function execute(int $tenantId, Orden $orden, OrdenItem $item, array $data): OrdenItem
    {
        if ($item->orden_id !== $orden->id || $item->tenant_id !== $tenantId) {
            throw new DomainException('El ítem no pertenece a la orden especificada.');
        }

        return DB::transaction(function () use ($orden, $item, $data): OrdenItem {
            $qty = isset($data['cantidad']) ? (float) $data['cantidad'] : (float) $item->cantidad;
            if ($qty <= 0) {
                throw new DomainException('La cantidad debe ser mayor a 0.');
            }

            $precioBase = isset($data['precio_unitario_con_iva'])
                ? (float) $data['precio_unitario_con_iva']
                : (float) $item->precio_unitario_con_iva;

            $descUnit = isset($data['descuento_monto'])
                ? (float) $data['descuento_monto']
                : (float) $item->descuento_monto;

            $tasaIvaVal = $item->tasa_iva instanceof TasaIva ? $item->tasa_iva->value : (int) $item->tasa_iva;

            $breakdown = $this->ivaCalculator->calculateItemBreakdown(
                cantidad: $qty,
                precioUnitarioConIva: $precioBase,
                descuentoMonto: $descUnit,
                costoUnitarioHistorico: (float) $item->costo_unitario_historico,
                tasaIva: $tasaIvaVal
            );

            $updatePayload = [
                'cantidad' => $qty,
                'precio_unitario_con_iva' => $breakdown['precio_unitario_con_iva'],
                'descuento_monto' => $breakdown['descuento_monto'],
                'precio_final_unitario' => $breakdown['precio_final_unitario'],
                'subtotal_bruto' => $breakdown['subtotal_bruto'],
                'subtotal_iva' => $breakdown['subtotal_iva'],
                'subtotal_neto_sin_iva' => $breakdown['subtotal_neto_sin_iva'],
                'costo_total_historico' => $breakdown['costo_total_historico'],
                'utilidad_bruta_con_iva' => $breakdown['utilidad_bruta_con_iva'],
                'utilidad_bruta_sin_iva' => $breakdown['utilidad_bruta_sin_iva'],
            ];

            if (array_key_exists('tecnico_ejecutor_id', $data)) {
                $updatePayload['tecnico_ejecutor_id'] = $data['tecnico_ejecutor_id'];
            }

            $item->update($updatePayload);

            $this->ivaCalculator->recalculateOrderTotals($orden);

            return $item;
        });
    }
}
