<?php

namespace App\Actions\Caja;

use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Models\ArchivoAdjunto;
use App\Models\Auditoria;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\CobroImputacion;
use App\Models\CobroMetodo;
use App\Models\Factura;
use App\Models\FacturaItem;
use App\Models\FacturaOrden;
use App\Models\MovimientoCaja;
use App\Models\MovimientoStock;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\OrdenTrabajo;
use App\Models\Presupuesto;
use App\Models\Producto;
use App\Models\SesionCaja;
use App\Models\User;
use App\Services\ProfitReportService;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DeleteSaleWithoutTraceAction
{
    public function __construct(
        protected ProfitReportService $profitReportService,
    ) {}

    /**
     * Elimina físicamente y sin dejar rastro una venta cobrada (cobro, movimientos de caja,
     * órdenes exclusivas, movimientos de stock, factura exclusiva y registros de auditoría),
     * restaurando exactamente los saldos de caja e inventario previos.
     *
     * @return array{
     *     numero_recibo: string,
     *     numeros_orden: list<string>
     * }
     */
    public function execute(int $tenantId, User $user, Cobro $cobro): array
    {
        if (! $user->isAdmin()) {
            throw new DomainException('Solo un administrador puede eliminar ventas sin dejar rastro.');
        }

        $result = DB::transaction(function () use ($tenantId, $cobro): array {
            /** @var Cobro|null $cobroBloqueado */
            $cobroBloqueado = Cobro::where('tenant_id', $tenantId)
                ->where('id', $cobro->id)
                ->lockForUpdate()
                ->first();

            if ($cobroBloqueado === null) {
                throw new DomainException('La venta o recibo seleccionado no existe.');
            }

            $numeroRecibo = $cobroBloqueado->numero_recibo;
            $clienteId = $cobroBloqueado->cliente_id;

            $cobroBloqueado->load(['metodos', 'imputaciones']);
            $ordenIds = $cobroBloqueado->imputaciones->pluck('orden_id')->unique()->values()->all();

            // Determinar qué órdenes pertenecen exclusivamente a este cobro vs órdenes con otros cobros
            $ordenesExclusivasIds = [];
            $ordenesCompartidasIds = [];

            foreach ($ordenIds as $ordId) {
                $otrosCobros = CobroImputacion::where('tenant_id', $tenantId)
                    ->where('orden_id', $ordId)
                    ->where('cobro_id', '!=', $cobroBloqueado->id)
                    ->exists();

                if ($otrosCobros) {
                    $ordenesCompartidasIds[] = $ordId;
                } else {
                    $ordenesExclusivasIds[] = $ordId;
                }
            }

            /** @var Collection<int, Orden> $ordenesExclusivas */
            $ordenesExclusivas = ! empty($ordenesExclusivasIds)
                ? Orden::where('tenant_id', $tenantId)
                    ->whereIn('id', $ordenesExclusivasIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                : new Collection;

            /** @var list<string> $numerosOrdenEliminadas */
            $numerosOrdenEliminadas = $ordenesExclusivas->pluck('numero_orden')->map(fn ($n): string => (string) $n)->values()->all();

            // Verificar facturas vinculadas a las órdenes exclusivas o a las imputaciones de este cobro
            $facturaIds = DB::table('factura_ordenes')
                ->whereIn('orden_id', $ordenesExclusivasIds)
                ->pluck('factura_id')
                ->merge($cobroBloqueado->imputaciones->pluck('factura_id')->filter())
                ->unique()
                ->values()
                ->all();

            $facturasExclusivasIds = [];
            if (! empty($facturaIds)) {
                /** @var Collection<int, Factura> $facturas */
                $facturas = Factura::where('tenant_id', $tenantId)
                    ->whereIn('id', $facturaIds)
                    ->lockForUpdate()
                    ->get();

                foreach ($facturas as $factura) {
                    $otrasOrdenesEnFactura = DB::table('factura_ordenes')
                        ->where('factura_id', $factura->id)
                        ->when(! empty($ordenesExclusivasIds), fn ($q) => $q->whereNotIn('orden_id', $ordenesExclusivasIds))
                        ->exists();

                    if ($otrasOrdenesEnFactura) {
                        throw new DomainException(
                            "No se puede borrar sin rastro porque la venta forma parte de la Factura consolidada N° {$factura->nro_completo} junto con otras órdenes."
                        );
                    }

                    $facturasExclusivasIds[] = $factura->id;
                }
            }

            // 1. Calcular el impacto del cobro original sobre su sesión de caja
            $efectivoIngreso = 0.0;
            $otrosIngreso = 0.0;
            /** @var CobroMetodo $metodo */
            foreach ($cobroBloqueado->metodos as $metodo) {
                /** @var MetodoPago|string $rawMetodo */
                $rawMetodo = $metodo->metodo_pago;
                $mVal = $rawMetodo instanceof MetodoPago
                    ? $rawMetodo->value
                    : (string) $rawMetodo;

                if ($mVal === MetodoPago::Efectivo->value) {
                    $efectivoIngreso += (float) $metodo->monto;
                } else {
                    $otrosIngreso += (float) $metodo->monto;
                }
            }

            // 2. Buscar movimientos de caja asociados a este cobro (ingreso original y eventual devolución previa)
            $movimientosDelCobro = MovimientoCaja::where('tenant_id', $tenantId)
                ->whereIn('origen_type', ['cobro', Cobro::class])
                ->where('origen_id', $cobroBloqueado->id)
                ->lockForUpdate()
                ->get();

            // Agrupar ajustes por sesion_caja_id para bloquear en orden ascendente
            /** @var array<int, array{ing_ef: float, ing_ot: float, eg_ef: float, eg_ot: float}> $ajustesPorSesion */
            $ajustesPorSesion = [
                (int) $cobroBloqueado->sesion_caja_id => [
                    'ing_ef' => round($efectivoIngreso, 2),
                    'ing_ot' => round($otrosIngreso, 2),
                    'eg_ef' => 0.0,
                    'eg_ot' => 0.0,
                ],
            ];

            foreach ($movimientosDelCobro as $mov) {
                if ($mov->tipo === 'egreso' && $mov->categoria_movimiento === 'devolucion_venta') {
                    $sesId = (int) $mov->sesion_caja_id;
                    if (! isset($ajustesPorSesion[$sesId])) {
                        $ajustesPorSesion[$sesId] = ['ing_ef' => 0.0, 'ing_ot' => 0.0, 'eg_ef' => 0.0, 'eg_ot' => 0.0];
                    }

                    $mPago = $mov->metodo_pago instanceof MetodoPago
                        ? $mov->metodo_pago->value
                        : (string) $mov->metodo_pago;

                    if ($mPago === MetodoPago::Efectivo->value) {
                        $ajustesPorSesion[$sesId]['eg_ef'] = round($ajustesPorSesion[$sesId]['eg_ef'] + (float) $mov->monto, 2);
                    } else {
                        $ajustesPorSesion[$sesId]['eg_ot'] = round($ajustesPorSesion[$sesId]['eg_ot'] + (float) $mov->monto, 2);
                    }
                }
            }

            $sesionIds = array_keys($ajustesPorSesion);
            sort($sesionIds);

            // 3. Ejecutar todo el borrado sin disparar eventos Auditable
            Model::withoutEvents(function () use (
                $tenantId,
                $cobroBloqueado,
                $clienteId,
                $sesionIds,
                $ajustesPorSesion,
                $movimientosDelCobro,
                $ordenesExclusivasIds,
                $ordenesCompartidasIds,
                $facturasExclusivasIds
            ): void {
                // A. Revertir saldos en SesionCaja(s)
                if (! empty($sesionIds)) {
                    $sesiones = SesionCaja::where('tenant_id', $tenantId)
                        ->whereIn('id', $sesionIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    foreach ($ajustesPorSesion as $sesId => $delta) {
                        /** @var SesionCaja|null $sesion */
                        $sesion = $sesiones->get($sesId);
                        if ($sesion === null) {
                            continue;
                        }

                        $sesion->total_ingresos_efectivo = max(0.0, round((float) $sesion->total_ingresos_efectivo - $delta['ing_ef'], 2));
                        $sesion->total_ingresos_otros = max(0.0, round((float) $sesion->total_ingresos_otros - $delta['ing_ot'], 2));
                        $sesion->total_egresos_efectivo = max(0.0, round((float) $sesion->total_egresos_efectivo - $delta['eg_ef'], 2));
                        $sesion->total_egresos_otros = max(0.0, round((float) $sesion->total_egresos_otros - $delta['eg_ot'], 2));
                        $sesion->saldo_esperado_efectivo = round(
                            (float) $sesion->monto_apertura_efectivo + (float) $sesion->total_ingresos_efectivo - (float) $sesion->total_egresos_efectivo,
                            2
                        );

                        $estadoSes = $sesion->estado instanceof EstadoSesionCaja
                            ? $sesion->estado
                            : EstadoSesionCaja::tryFrom((string) $sesion->estado);

                        if ($estadoSes === EstadoSesionCaja::Cerrada && $sesion->saldo_declarado_cierre !== null) {
                            $sesion->diferencia_arqueo = round(
                                (float) $sesion->saldo_declarado_cierre - (float) $sesion->saldo_esperado_efectivo,
                                2
                            );
                        }

                        $sesion->save();
                    }
                }

                // B. Eliminar movimientos de caja ligados al cobro
                if ($movimientosDelCobro->isNotEmpty()) {
                    MovimientoCaja::where('tenant_id', $tenantId)
                        ->whereIn('id', $movimientosDelCobro->pluck('id')->all())
                        ->delete();
                }

                // C. Restaurar stock físico y borrar movimientos de kardex de órdenes exclusivas
                if (! empty($ordenesExclusivasIds)) {
                    $stockMovements = MovimientoStock::where('tenant_id', $tenantId)
                        ->whereIn('origen_type', ['orden', Orden::class])
                        ->whereIn('origen_id', $ordenesExclusivasIds)
                        ->lockForUpdate()
                        ->get();

                    if ($stockMovements->isNotEmpty()) {
                        /** @var array<int, float> $stockAdjustments */
                        $stockAdjustments = [];
                        foreach ($stockMovements as $sm) {
                            $pId = (int) $sm->producto_id;
                            $qty = (float) $sm->cantidad;
                            // Si fue entrada (+stock en su momento), al borrar debemos restar; si fue salida (-stock), debemos sumar.
                            $delta = $sm->tipo->esEntrada() ? -$qty : $qty;
                            $stockAdjustments[$pId] = round(($stockAdjustments[$pId] ?? 0.0) + $delta, 2);
                        }

                        $productIds = array_keys($stockAdjustments);
                        sort($productIds);

                        $productos = Producto::where('tenant_id', $tenantId)
                            ->whereIn('id', $productIds)
                            ->orderBy('id')
                            ->lockForUpdate()
                            ->get()
                            ->keyBy('id');

                        foreach ($stockAdjustments as $pId => $delta) {
                            /** @var Producto|null $producto */
                            $producto = $productos->get($pId);
                            if ($producto !== null && $delta !== 0.0) {
                                $producto->stock_actual = round((float) $producto->stock_actual + $delta, 2);
                                $producto->save();
                            }
                        }

                        MovimientoStock::where('tenant_id', $tenantId)
                            ->whereIn('id', $stockMovements->pluck('id')->all())
                            ->delete();
                    }
                }

                // D. Recolectar IDs para limpieza de auditorías y adjuntos
                $ordenItemIds = ! empty($ordenesExclusivasIds)
                    ? OrdenItem::where('tenant_id', $tenantId)->whereIn('orden_id', $ordenesExclusivasIds)->pluck('id')->all()
                    : [];
                $ordenTrabajoIds = ! empty($ordenesExclusivasIds)
                    ? OrdenTrabajo::where('tenant_id', $tenantId)->whereIn('orden_id', $ordenesExclusivasIds)->pluck('id')->all()
                    : [];
                $cobroMetodoIds = CobroMetodo::where('cobro_id', $cobroBloqueado->id)->pluck('id')->all();
                $cobroImputacionIds = CobroImputacion::where('cobro_id', $cobroBloqueado->id)->pluck('id')->all();

                // E. Eliminar facturas exclusivas
                if (! empty($facturasExclusivasIds)) {
                    $adjuntosFactura = ArchivoAdjunto::where('tenant_id', $tenantId)
                        ->where('adjuntable_type', Factura::class)
                        ->whereIn('adjuntable_id', $facturasExclusivasIds)
                        ->get();
                    foreach ($adjuntosFactura as $adj) {
                        Storage::disk('public')->delete($adj->ruta_storage);
                        $adj->delete();
                    }

                    FacturaItem::whereIn('factura_id', $facturasExclusivasIds)->delete();
                    FacturaOrden::where('tenant_id', $tenantId)->whereIn('factura_id', $facturasExclusivasIds)->delete();
                    Factura::where('tenant_id', $tenantId)->whereIn('id', $facturasExclusivasIds)->delete();

                    Auditoria::where('tenant_id', $tenantId)
                        ->where('auditable_type', Factura::class)
                        ->whereIn('auditable_id', $facturasExclusivasIds)
                        ->delete();
                }

                // F. Eliminar imputaciones, métodos y cabecera del cobro
                CobroImputacion::where('cobro_id', $cobroBloqueado->id)->delete();
                CobroMetodo::where('cobro_id', $cobroBloqueado->id)->delete();
                $cobroBloqueado->delete();

                // G. Si hubiera órdenes compartidas con otros cobros, recalcular su saldo pendiente
                if (! empty($ordenesCompartidasIds)) {
                    $ordenesCompartidas = Orden::where('tenant_id', $tenantId)
                        ->whereIn('id', $ordenesCompartidasIds)
                        ->lockForUpdate()
                        ->get();

                    foreach ($ordenesCompartidas as $ordComp) {
                        $totalPagadoConfirmado = (float) CobroImputacion::where('tenant_id', $tenantId)
                            ->where('orden_id', $ordComp->id)
                            ->whereHas('cobro', fn ($q) => $q->where('estado', 'confirmado'))
                            ->sum('monto_imputado');

                        $ordComp->monto_pagado = round($totalPagadoConfirmado, 2);
                        $ordComp->saldo_pendiente = max(0.0, round((float) $ordComp->total_general - $ordComp->monto_pagado, 2));
                        $ordComp->estado_pago = $ordComp->saldo_pendiente <= 0
                            ? EstadoPagoOrden::Pagado
                            : ($ordComp->monto_pagado > 0 ? EstadoPagoOrden::Parcial : EstadoPagoOrden::Pendiente);

                        if ($ordComp->estado_operativo === EstadoOperativoOrden::Completada && $ordComp->saldo_pendiente > 0 && $ordComp->ordenTrabajo()->exists()) {
                            $ordComp->estado_operativo = EstadoOperativoOrden::FinalizadaTaller;
                        }

                        $ordComp->save();
                    }
                }

                // H. Eliminar órdenes exclusivas y sus relaciones
                if (! empty($ordenesExclusivasIds)) {
                    Presupuesto::where('tenant_id', $tenantId)
                        ->whereIn('orden_id', $ordenesExclusivasIds)
                        ->update(['orden_id' => null]);

                    $adjuntosOrdenes = ArchivoAdjunto::where('tenant_id', $tenantId)
                        ->where(function ($q) use ($ordenesExclusivasIds, $ordenTrabajoIds): void {
                            $q->where(function ($q1) use ($ordenesExclusivasIds): void {
                                $q1->where('adjuntable_type', Orden::class)->whereIn('adjuntable_id', $ordenesExclusivasIds);
                            });
                            if (! empty($ordenTrabajoIds)) {
                                $q->orWhere(function ($q2) use ($ordenTrabajoIds): void {
                                    $q2->where('adjuntable_type', OrdenTrabajo::class)->whereIn('adjuntable_id', $ordenTrabajoIds);
                                });
                            }
                        })
                        ->get();

                    foreach ($adjuntosOrdenes as $adj) {
                        Storage::disk('public')->delete($adj->ruta_storage);
                        $adj->delete();
                    }

                    FacturaOrden::where('tenant_id', $tenantId)->whereIn('orden_id', $ordenesExclusivasIds)->delete();
                    OrdenItem::where('tenant_id', $tenantId)->whereIn('orden_id', $ordenesExclusivasIds)->delete();
                    OrdenTrabajo::where('tenant_id', $tenantId)->whereIn('orden_id', $ordenesExclusivasIds)->delete();
                    Orden::where('tenant_id', $tenantId)->whereIn('id', $ordenesExclusivasIds)->delete();
                }

                // I. Limpiar todo rastro en tabla auditorias
                $auditPairs = [
                    [Cobro::class, [$cobroBloqueado->id]],
                    [CobroMetodo::class, $cobroMetodoIds],
                    [CobroImputacion::class, $cobroImputacionIds],
                    [Orden::class, $ordenesExclusivasIds],
                    [OrdenItem::class, $ordenItemIds],
                    [OrdenTrabajo::class, $ordenTrabajoIds],
                ];

                foreach ($auditPairs as [$type, $ids]) {
                    if (! empty($ids)) {
                        Auditoria::where('tenant_id', $tenantId)
                            ->where('auditable_type', $type)
                            ->whereIn('auditable_id', $ids)
                            ->delete();
                    }
                }

                // J. Recalcular saldo_pendiente_cache del cliente sin registrar auditoría
                /** @var Cliente|null $cliente */
                $cliente = Cliente::where('tenant_id', $tenantId)
                    ->where('id', $clienteId)
                    ->lockForUpdate()
                    ->first();

                if ($cliente !== null) {
                    $nuevoSaldo = (float) Orden::where('tenant_id', $tenantId)
                        ->where('cliente_id', $cliente->id)
                        ->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada)
                        ->whereIn('estado_pago', [
                            EstadoPagoOrden::Pendiente,
                            EstadoPagoOrden::Parcial,
                            EstadoPagoOrden::AcumuladoCuenta,
                        ])
                        ->sum('saldo_pendiente');
                    $cliente->saldo_pendiente_cache = round($nuevoSaldo, 2);
                    $cliente->save();
                }
            });

            return [
                'numero_recibo' => $numeroRecibo,
                'numeros_orden' => $numerosOrdenEliminadas,
            ];
        });

        $this->profitReportService->invalidateDashboardCache($tenantId);

        return $result;
    }
}
