<?php

namespace App\Services;

use App\Enums\EstadoGastoOperativo;
use App\Enums\EstadoOperativoOrden;
use App\Enums\TasaIva;
use App\Models\Compra;
use App\Models\GastoOperativo;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\Presupuesto;
use App\Models\PresupuestoItem;
use Carbon\Carbon;

class IvaCalculatorService
{
    /**
     * Calcula el desglose financiero e impositivo de un ítem según la legislación tributaria paraguaya.
     *
     * @return array{
     *     precio_unitario_con_iva: float,
     *     descuento_monto: float,
     *     precio_final_unitario: float,
     *     costo_unitario_historico: float,
     *     tasa_iva: int,
     *     subtotal_bruto: float,
     *     subtotal_iva: float,
     *     subtotal_neto_sin_iva: float,
     *     costo_total_historico: float,
     *     utilidad_bruta_con_iva: float,
     *     utilidad_bruta_sin_iva: float
     * }
     */
    public function calculateItemBreakdown(
        float $cantidad,
        float $precioUnitarioConIva,
        float $descuentoMonto,
        float $costoUnitarioHistorico,
        int $tasaIva
    ): array {
        $precioFinalUnitario = max(0.0, round($precioUnitarioConIva - $descuentoMonto, 2));
        $subtotalBruto = round($cantidad * $precioFinalUnitario, 2);

        $subtotalIva = match ($tasaIva) {
            10 => round($subtotalBruto / 11, 2),
            5 => round($subtotalBruto / 21, 2),
            default => 0.0,
        };

        $subtotalNetoSinIva = round($subtotalBruto - $subtotalIva, 2);
        $costoTotalHistorico = round($cantidad * $costoUnitarioHistorico, 2);
        $utilidadBrutaConIva = round($subtotalBruto - $costoTotalHistorico, 2);
        $utilidadBrutaSinIva = round($subtotalNetoSinIva - $costoTotalHistorico, 2);

        return [
            'precio_unitario_con_iva' => round($precioUnitarioConIva, 2),
            'descuento_monto' => round($descuentoMonto, 2),
            'precio_final_unitario' => $precioFinalUnitario,
            'costo_unitario_historico' => round($costoUnitarioHistorico, 2),
            'tasa_iva' => $tasaIva,
            'subtotal_bruto' => $subtotalBruto,
            'subtotal_iva' => $subtotalIva,
            'subtotal_neto_sin_iva' => $subtotalNetoSinIva,
            'costo_total_historico' => $costoTotalHistorico,
            'utilidad_bruta_con_iva' => $utilidadBrutaConIva,
            'utilidad_bruta_sin_iva' => $utilidadBrutaSinIva,
        ];
    }

    /**
     * Recalcula y persiste de forma atómica los totales financieros de una Orden.
     */
    public function recalculateOrderTotals(Orden $orden): Orden
    {
        $items = $orden->items()->get();

        $subtotalBruto = 0.0;
        $descuentoTotal = 0.0;
        $totalGravado10 = 0.0;
        $totalIva10 = 0.0;
        $totalGravado5 = 0.0;
        $totalIva5 = 0.0;
        $totalExento = 0.0;
        $costoTotalHistorico = 0.0;

        /** @var OrdenItem $item */
        foreach ($items as $item) {
            $cant = (float) $item->cantidad;
            $precioBase = (float) $item->precio_unitario_con_iva;
            $descUnit = (float) $item->descuento_monto;

            $subtotalBruto += round($cant * $precioBase, 2);
            $descuentoTotal += round($cant * $descUnit, 2);
            $costoTotalHistorico += (float) $item->costo_total_historico;

            $tasa = $item->tasa_iva instanceof TasaIva ? $item->tasa_iva->value : (int) $item->tasa_iva;

            if ($tasa === 10) {
                $totalGravado10 += (float) $item->subtotal_neto_sin_iva;
                $totalIva10 += (float) $item->subtotal_iva;
            } elseif ($tasa === 5) {
                $totalGravado5 += (float) $item->subtotal_neto_sin_iva;
                $totalIva5 += (float) $item->subtotal_iva;
            } else {
                $totalExento += (float) $item->subtotal_bruto;
            }
        }

        $totalNetoSinIva = round($totalGravado10 + $totalGravado5 + $totalExento, 2);
        $totalGeneral = round($totalNetoSinIva + $totalIva10 + $totalIva5, 2);
        $montoPagado = (float) ($orden->monto_pagado ?? 0);
        $saldoPendiente = max(0.0, round($totalGeneral - $montoPagado, 2));

        $orden->forceFill([
            'subtotal_bruto' => round($subtotalBruto, 2),
            'descuento_total' => round($descuentoTotal, 2),
            'total_gravado_10' => round($totalGravado10, 2),
            'total_iva_10' => round($totalIva10, 2),
            'total_gravado_5' => round($totalGravado5, 2),
            'total_iva_5' => round($totalIva5, 2),
            'total_exento' => round($totalExento, 2),
            'total_neto_sin_iva' => $totalNetoSinIva,
            'total_general' => $totalGeneral,
            'costo_total_historico' => round($costoTotalHistorico, 2),
            'monto_pagado' => round($montoPagado, 2),
            'saldo_pendiente' => $saldoPendiente,
        ])->save();

        return $orden;
    }

    /**
     * Recalcula y persiste de forma atómica los totales financieros de un Presupuesto / Cotización.
     */
    public function recalculatePresupuestoTotals(Presupuesto $presupuesto): Presupuesto
    {
        $items = $presupuesto->items()->get();

        $subtotalBruto = 0.0;
        $descuentoTotal = 0.0;
        $totalGravado10 = 0.0;
        $totalIva10 = 0.0;
        $totalGravado5 = 0.0;
        $totalIva5 = 0.0;
        $totalExento = 0.0;

        /** @var PresupuestoItem $item */
        foreach ($items as $item) {
            $cant = (float) $item->cantidad;
            $precioBase = (float) $item->precio_unitario_con_iva;
            $descUnit = (float) $item->descuento_monto;

            $subtotalBruto += round($cant * $precioBase, 2);
            $descuentoTotal += round($cant * $descUnit, 2);

            $tasa = $item->tasa_iva instanceof TasaIva ? $item->tasa_iva->value : (int) $item->tasa_iva;

            if ($tasa === 10) {
                $totalGravado10 += (float) $item->subtotal_neto_sin_iva;
                $totalIva10 += (float) $item->subtotal_iva;
            } elseif ($tasa === 5) {
                $totalGravado5 += (float) $item->subtotal_neto_sin_iva;
                $totalIva5 += (float) $item->subtotal_iva;
            } else {
                $totalExento += (float) $item->subtotal_bruto;
            }
        }

        $totalNetoSinIva = round($totalGravado10 + $totalGravado5 + $totalExento, 2);
        $totalGeneral = round($totalNetoSinIva + $totalIva10 + $totalIva5, 2);

        $presupuesto->forceFill([
            'subtotal_bruto' => round($subtotalBruto, 2),
            'descuento_total' => round($descuentoTotal, 2),
            'total_gravado_10' => round($totalGravado10, 2),
            'total_iva_10' => round($totalIva10, 2),
            'total_gravado_5' => round($totalGravado5, 2),
            'total_iva_5' => round($totalIva5, 2),
            'total_exento' => round($totalExento, 2),
            'total_neto_sin_iva' => $totalNetoSinIva,
            'total_general' => $totalGeneral,
        ])->save();

        return $presupuesto;
    }

    /**
     * Calcula la liquidación fiscal y discriminación de IVA (Débito vs Crédito) en un rango de fechas.
     *
     * @return array{
     *     periodo: array{desde: string, hasta: string},
     *     debito_fiscal: array{
     *         gravado_10: float,
     *         iva_10: float,
     *         gravado_5: float,
     *         iva_5: float,
     *         exento: float,
     *         total_debito: float
     *     },
     *     credito_fiscal: array{
     *         gastos_neto: float,
     *         gastos_iva: float,
     *         compras_neto: float,
     *         compras_iva: float,
     *         total_credito: float
     *     },
     *     saldo_tecnico: float,
     *     estado_saldo: 'a_pagar'|'a_favor'|'equilibrado'
     * }
     */
    public function calculateFiscalSummary(int $tenantId, string $fechaDesde, string $fechaHasta): array
    {
        $start = Carbon::parse($fechaDesde)->startOfDay();
        $end = Carbon::parse($fechaHasta)->endOfDay();

        // 1. Débito Fiscal desde Órdenes Completadas
        $ordenesData = Orden::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('estado_operativo', EstadoOperativoOrden::Completada->value)
            ->whereBetween('fecha_emision', [$start, $end])
            ->selectRaw('
                COALESCE(SUM(total_gravado_10), 0) as gravado_10,
                COALESCE(SUM(total_iva_10), 0) as iva_10,
                COALESCE(SUM(total_gravado_5), 0) as gravado_5,
                COALESCE(SUM(total_iva_5), 0) as iva_5,
                COALESCE(SUM(total_exento), 0) as exento
            ')
            ->first();

        $gravado10 = round((float) ($ordenesData->gravado_10 ?? 0), 2);
        $iva10 = round((float) ($ordenesData->iva_10 ?? 0), 2);
        $gravado5 = round((float) ($ordenesData->gravado_5 ?? 0), 2);
        $iva5 = round((float) ($ordenesData->iva_5 ?? 0), 2);
        $exento = round((float) ($ordenesData->exento ?? 0), 2);
        $totalDebito = round($iva10 + $iva5, 2);

        // 2. Crédito Fiscal desde Gastos Operativos
        $gastosData = GastoOperativo::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('estado', EstadoGastoOperativo::Registrado->value)
            ->whereBetween('fecha_gasto', [$fechaDesde, $fechaHasta])
            ->selectRaw('
                COALESCE(SUM(monto_neto_sin_iva), 0) as neto,
                COALESCE(SUM(monto_iva_credito), 0) as iva
            ')
            ->first();

        $gastosNeto = round((float) ($gastosData->neto ?? 0), 2);
        $gastosIva = round((float) ($gastosData->iva ?? 0), 2);

        // 3. Crédito Fiscal desde Compras de Inventario / Insumos
        $comprasData = Compra::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('estado', 'registrada')
            ->whereBetween('fecha_compra', [$fechaDesde, $fechaHasta])
            ->selectRaw('
                COALESCE(SUM(subtotal_neto), 0) as neto,
                COALESCE(SUM(monto_iva), 0) as iva
            ')
            ->first();

        $comprasNeto = round((float) ($comprasData->neto ?? 0), 2);
        $comprasIva = round((float) ($comprasData->iva ?? 0), 2);

        $totalCredito = round($gastosIva + $comprasIva, 2);
        $saldoTecnico = round($totalDebito - $totalCredito, 2);

        $estadoSaldo = match (true) {
            $saldoTecnico > 0 => 'a_pagar',
            $saldoTecnico < 0 => 'a_favor',
            default => 'equilibrado',
        };

        return [
            'periodo' => [
                'desde' => $fechaDesde,
                'hasta' => $fechaHasta,
            ],
            'debito_fiscal' => [
                'gravado_10' => $gravado10,
                'iva_10' => $iva10,
                'gravado_5' => $gravado5,
                'iva_5' => $iva5,
                'exento' => $exento,
                'total_debito' => $totalDebito,
            ],
            'credito_fiscal' => [
                'gastos_neto' => $gastosNeto,
                'gastos_iva' => $gastosIva,
                'compras_neto' => $comprasNeto,
                'compras_iva' => $comprasIva,
                'total_credito' => $totalCredito,
            ],
            'saldo_tecnico' => $saldoTecnico,
            'estado_saldo' => $estadoSaldo,
        ];
    }
}
