<?php

namespace App\Actions\Caja;

use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\TasaIva;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Services\IvaCalculatorService;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ApplyOrderDiscountAction
{
    public function __construct(
        protected IvaCalculatorService $ivaCalculator
    ) {}

    /**
     * Aplica descuentos por ítem o al total de una orden comercial.
     *
     * @param array{
     *     tipo_descuento?: 'items'|'total',
     *     descuento_total?: ?float,
     *     porcentaje_total?: ?float,
     *     items?: list<array{
     *         id: int,
     *         descuento_monto: float|int
     *     }>
     * } $data
     */
    public function execute(int $tenantId, int $userId, Orden $orden, array $data): Orden
    {
        if ((int) $orden->tenant_id !== $tenantId) {
            throw new DomainException('La orden no pertenece a la empresa actual.');
        }

        if ($orden->estado_operativo === EstadoOperativoOrden::Anulada) {
            throw new DomainException('No se pueden aplicar descuentos a una orden anulada.');
        }

        if (in_array($orden->estado_facturacion, [EstadoFacturacion::FacturadoTotal, EstadoFacturacion::FacturadoParcial], true)) {
            throw new DomainException('No se pueden modificar los descuentos de una orden que ya cuenta con Factura Legal emitida.');
        }

        return DB::transaction(function () use ($orden, $data): Orden {
            /** @var Collection<int, OrdenItem> $items */
            $items = $orden->items()->lockForUpdate()->get();

            if ($items->isEmpty()) {
                throw new DomainException('La orden no posee ítems para aplicar descuentos.');
            }

            // Calcular el subtotal bruto base (suma de cantidad * precio_unitario_con_iva original)
            $subtotalBrutoOriginal = 0.0;
            foreach ($items as $it) {
                $subtotalBrutoOriginal += round((float) $it->cantidad * (float) $it->precio_unitario_con_iva, 2);
            }
            $subtotalBrutoOriginal = round($subtotalBrutoOriginal, 2);

            $tipo = $data['tipo_descuento'] ?? (isset($data['items']) && count($data['items']) > 0 ? 'items' : 'total');

            if ($tipo === 'total') {
                // Descuento al total (monto fijo o porcentaje)
                $descuentoTotalDeseado = 0.0;
                if (! empty($data['porcentaje_total']) && (float) $data['porcentaje_total'] > 0) {
                    $pct = min(100.0, max(0.0, (float) $data['porcentaje_total']));
                    $descuentoTotalDeseado = round($subtotalBrutoOriginal * ($pct / 100.0), 2);
                } elseif (isset($data['descuento_total'])) {
                    $descuentoTotalDeseado = round(max(0.0, (float) $data['descuento_total']), 2);
                }

                if ($descuentoTotalDeseado > $subtotalBrutoOriginal) {
                    throw new DomainException("El descuento total ({$descuentoTotalDeseado} Gs.) no puede superar el subtotal bruto de la orden ({$subtotalBrutoOriginal} Gs.).");
                }

                $nuevoTotalEstimado = round($subtotalBrutoOriginal - $descuentoTotalDeseado, 2);
                $montoPagado = (float) ($orden->monto_pagado ?? 0);
                if ($nuevoTotalEstimado < $montoPagado) {
                    throw new DomainException('El nuevo total con descuento ('.number_format($nuevoTotalEstimado, 0, ',', '.').' Gs.) no puede ser inferior a los pagos ya registrados ('.number_format($montoPagado, 0, ',', '.').' Gs.).');
                }

                // Distribuir el descuento total proporcionalmente entre todos los ítems
                $descuentoAcumulado = 0.0;
                $totalItems = $items->count();

                foreach ($items as $index => $item) {
                    $cant = (float) $item->cantidad;
                    $precioBase = (float) $item->precio_unitario_con_iva;
                    $itemBruto = round($cant * $precioBase, 2);

                    if ($index === $totalItems - 1) {
                        // El último ítem absorbe la diferencia exacta de redondeo
                        $itemDescuentoTotal = max(0.0, round($descuentoTotalDeseado - $descuentoAcumulado, 2));
                    } else {
                        $peso = $subtotalBrutoOriginal > 0 ? ($itemBruto / $subtotalBrutoOriginal) : 0;
                        $itemDescuentoTotal = min($itemBruto, round($descuentoTotalDeseado * $peso, 2));
                        $descuentoAcumulado += $itemDescuentoTotal;
                    }

                    $descUnit = $cant > 0 ? round($itemDescuentoTotal / $cant, 2) : 0.0;
                    $descUnit = min($precioBase, $descUnit);

                    $tasaVal = $item->tasa_iva instanceof TasaIva ? $item->tasa_iva->value : (int) $item->tasa_iva;
                    $breakdown = $this->ivaCalculator->calculateItemBreakdown(
                        cantidad: $cant,
                        precioUnitarioConIva: $precioBase,
                        descuentoMonto: $descUnit,
                        costoUnitarioHistorico: (float) $item->costo_unitario_historico,
                        tasaIva: $tasaVal
                    );

                    $item->update([
                        'descuento_monto' => $breakdown['descuento_monto'],
                        'precio_final_unitario' => $breakdown['precio_final_unitario'],
                        'subtotal_bruto' => $breakdown['subtotal_bruto'],
                        'subtotal_iva' => $breakdown['subtotal_iva'],
                        'subtotal_neto_sin_iva' => $breakdown['subtotal_neto_sin_iva'],
                        'utilidad_bruta_con_iva' => $breakdown['utilidad_bruta_con_iva'],
                        'utilidad_bruta_sin_iva' => $breakdown['utilidad_bruta_sin_iva'],
                    ]);
                }
            } else {
                // Descuento individual por ítem
                $itemsPayload = collect($data['items'] ?? [])->keyBy('id');

                foreach ($items as $item) {
                    if (! $itemsPayload->has($item->id)) {
                        continue;
                    }

                    $itemData = $itemsPayload->get($item->id);
                    $descUnit = round(max(0.0, (float) ($itemData['descuento_monto'] ?? 0)), 2);
                    $precioBase = (float) $item->precio_unitario_con_iva;

                    if ($descUnit > $precioBase) {
                        throw new DomainException("El descuento unitario para '{$item->descripcion_historica}' no puede ser superior a su precio base (".number_format($precioBase, 0, ',', '.').' Gs.).');
                    }

                    $cant = (float) $item->cantidad;
                    $tasaVal = $item->tasa_iva instanceof TasaIva ? $item->tasa_iva->value : (int) $item->tasa_iva;

                    $breakdown = $this->ivaCalculator->calculateItemBreakdown(
                        cantidad: $cant,
                        precioUnitarioConIva: $precioBase,
                        descuentoMonto: $descUnit,
                        costoUnitarioHistorico: (float) $item->costo_unitario_historico,
                        tasaIva: $tasaVal
                    );

                    $item->update([
                        'descuento_monto' => $breakdown['descuento_monto'],
                        'precio_final_unitario' => $breakdown['precio_final_unitario'],
                        'subtotal_bruto' => $breakdown['subtotal_bruto'],
                        'subtotal_iva' => $breakdown['subtotal_iva'],
                        'subtotal_neto_sin_iva' => $breakdown['subtotal_neto_sin_iva'],
                        'utilidad_bruta_con_iva' => $breakdown['utilidad_bruta_con_iva'],
                        'utilidad_bruta_sin_iva' => $breakdown['utilidad_bruta_sin_iva'],
                    ]);
                }
            }

            // Recalcular los totales de la orden
            $oldSaldo = (float) $orden->saldo_pendiente;
            $this->ivaCalculator->recalculateOrderTotals($orden);
            $orden->refresh();
            $newSaldo = (float) $orden->saldo_pendiente;

            $montoPagado = (float) ($orden->monto_pagado ?? 0);
            if ((float) $orden->total_general < $montoPagado) {
                throw new DomainException('El total resultante tras los descuentos ('.number_format((float) $orden->total_general, 0, ',', '.').' Gs.) no puede ser inferior a lo ya pagado ('.number_format($montoPagado, 0, ',', '.').' Gs.).');
            }

            // Si la orden ya estaba devengada a cuenta corriente, ajustar el saldo cacheado del cliente
            if ($orden->estado_pago === EstadoPagoOrden::AcumuladoCuenta) {
                $diferenciaSaldo = round($oldSaldo - $newSaldo, 2);
                if ($diferenciaSaldo !== 0.0 && $orden->cliente_id) {
                    $cliente = $orden->cliente;
                    if ($cliente && $cliente->saldo_pendiente_cache !== null) {
                        $cliente->saldo_pendiente_cache = max(0.0, round((float) $cliente->saldo_pendiente_cache - $diferenciaSaldo, 2));
                        $cliente->save();
                    }
                }
            }

            return $orden->loadMissing(['items', 'cliente', 'vehiculo']);
        });
    }
}
