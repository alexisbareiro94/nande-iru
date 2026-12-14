<?php

namespace App\Actions\Caja;

use App\Actions\Facturacion\VoidInvoiceAction;
use App\Actions\Inventario\RecordStockMovementAction;
use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Enums\TipoItem;
use App\Enums\TipoMovimientoStock;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\CobroImputacion;
use App\Models\Factura;
use App\Models\MovimientoCaja;
use App\Models\MovimientoStock;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\SesionCaja;
use App\Services\ProfitReportService;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CancelSaleAction
{
    public function __construct(
        protected RecordStockMovementAction $recordStockMovementAction,
        protected VoidInvoiceAction $voidInvoiceAction,
        protected ProfitReportService $profitReportService,
    ) {}

    /**
     * Anula una venta cobrada registrando el egreso de devolución en caja (con referencia a la venta y método),
     * revirtiendo el estado de la orden, el stock en Kardex (si corresponde) y la factura vinculada.
     *
     * @param array{
     *     sesion_caja_id: int,
     *     metodo_devolucion: string,
     *     referencia_devolucion?: ?string,
     *     motivo: string,
     *     devolver_stock?: bool
     * } $data
     */
    public function execute(int $tenantId, int $userId, Cobro $cobro, array $data): Cobro
    {
        $motivo = trim($data['motivo']);
        if ($motivo === '') {
            throw new DomainException('Debe ingresar un motivo para anular la venta.');
        }

        $metodo = MetodoPago::tryFrom($data['metodo_devolucion']);
        if ($metodo === null || $metodo === MetodoPago::Mixto) {
            throw new DomainException('El método de devolución seleccionado no es válido.');
        }

        $referencia = ! empty($data['referencia_devolucion']) ? trim((string) $data['referencia_devolucion']) : null;
        $devolverStock = array_key_exists('devolver_stock', $data) ? (bool) $data['devolver_stock'] : true;

        $cobroAnulado = DB::transaction(function () use ($tenantId, $userId, $cobro, $data, $motivo, $metodo, $referencia, $devolverStock): Cobro {
            /** @var Cobro|null $cobroBloqueado */
            $cobroBloqueado = Cobro::where('tenant_id', $tenantId)
                ->where('id', $cobro->id)
                ->lockForUpdate()
                ->first();

            if ($cobroBloqueado === null) {
                throw new DomainException('La venta o recibo seleccionado no existe.');
            }

            if ($cobroBloqueado->estado !== 'confirmado') {
                throw new DomainException("El recibo {$cobroBloqueado->numero_recibo} ya se encuentra anulado.");
            }

            /** @var SesionCaja|null $sesion */
            $sesion = SesionCaja::where('tenant_id', $tenantId)
                ->where('id', (int) $data['sesion_caja_id'])
                ->where('estado', EstadoSesionCaja::Abierta)
                ->lockForUpdate()
                ->first();

            if ($sesion === null) {
                throw new DomainException('No hay una sesión de caja abierta válida para registrar la devolución.');
            }

            $monto = round((float) $cobroBloqueado->monto_total_cobrado, 2);

            if ($metodo === MetodoPago::Efectivo) {
                $saldoDisponible = round((float) $sesion->saldo_esperado_efectivo, 2);
                if ($monto > $saldoDisponible) {
                    throw new DomainException(
                        'El monto a devolver en efectivo ('.number_format($monto, 0, ',', '.').' Gs.) supera el saldo disponible en gaveta ('.number_format($saldoDisponible, 0, ',', '.').' Gs.).'
                    );
                }
                $sesion->total_egresos_efectivo = round((float) $sesion->total_egresos_efectivo + $monto, 2);
            } else {
                $sesion->total_egresos_otros = round((float) $sesion->total_egresos_otros + $monto, 2);
            }

            $sesion->saldo_esperado_efectivo = round(
                (float) $sesion->monto_apertura_efectivo + (float) $sesion->total_ingresos_efectivo - (float) $sesion->total_egresos_efectivo,
                2
            );
            $sesion->save();

            /** @var Cliente|null $cliente */
            $cliente = Cliente::where('tenant_id', $tenantId)
                ->where('id', $cobroBloqueado->cliente_id)
                ->lockForUpdate()
                ->first();

            /** @var Collection<int, CobroImputacion> $imputaciones */
            $imputaciones = $cobroBloqueado->imputaciones()->orderBy('orden_id')->get();
            $ordenIds = $imputaciones->pluck('orden_id')->unique()->values()->all();

            /** @var Collection<int, Orden> $ordenes */
            $ordenes = Orden::where('tenant_id', $tenantId)
                ->whereIn('id', $ordenIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Verificar facturas emitidas ligadas a las órdenes de este cobro
            $facturaIds = DB::table('factura_ordenes')
                ->whereIn('orden_id', $ordenIds)
                ->pluck('factura_id')
                ->merge($imputaciones->pluck('factura_id')->filter())
                ->unique()
                ->values()
                ->all();

            if (! empty($facturaIds)) {
                /** @var Collection<int, Factura> $facturas */
                $facturas = Factura::where('tenant_id', $tenantId)
                    ->whereIn('id', $facturaIds)
                    ->where('estado', 'emitida')
                    ->lockForUpdate()
                    ->get();

                foreach ($facturas as $factura) {
                    $otrasOrdenesCount = DB::table('factura_ordenes')
                        ->where('factura_id', $factura->id)
                        ->whereNotIn('orden_id', $ordenIds)
                        ->count();

                    if ($otrasOrdenesCount > 0) {
                        throw new DomainException(
                            "Esta venta integra la Factura consolidada N° {$factura->nro_completo} junto con otras órdenes. Anule primero esa factura en el módulo de Facturación."
                        );
                    }

                    $this->voidInvoiceAction->execute($tenantId, $userId, $factura);
                }
            }

            // Revertir órdenes vinculadas
            foreach ($imputaciones as $imp) {
                $orden = $ordenes->get($imp->orden_id);
                if ($orden === null) {
                    continue;
                }

                $tieneOtrosCobrosConfirmados = CobroImputacion::where('tenant_id', $tenantId)
                    ->where('orden_id', $orden->id)
                    ->where('cobro_id', '!=', $cobroBloqueado->id)
                    ->whereHas('cobro', fn ($q) => $q->where('estado', 'confirmado'))
                    ->exists();

                if ($tieneOtrosCobrosConfirmados) {
                    $orden->monto_pagado = max(0.0, round((float) $orden->monto_pagado - (float) $imp->monto_imputado, 2));
                    $orden->saldo_pendiente = max(0.0, round((float) $orden->total_general - (float) $orden->monto_pagado, 2));
                    $orden->estado_pago = $orden->monto_pagado > 0 ? EstadoPagoOrden::Parcial : EstadoPagoOrden::Pendiente;
                    if ($orden->estado_operativo === EstadoOperativoOrden::Completada && $orden->saldo_pendiente > 0 && $orden->ordenTrabajo()->exists()) {
                        $orden->estado_operativo = EstadoOperativoOrden::FinalizadaTaller;
                    }
                    $orden->save();

                    continue;
                }

                // Revertir stock si la orden había descontado inventario y no fue revertido antes
                if ($devolverStock && in_array($orden->estado_operativo, [EstadoOperativoOrden::Completada, EstadoOperativoOrden::FinalizadaTaller], true)) {
                    $yaRevertido = MovimientoStock::where('tenant_id', $tenantId)
                        ->whereIn('origen_type', ['orden', Orden::class])
                        ->where('origen_id', $orden->id)
                        ->where('tipo', TipoMovimientoStock::AnulacionVenta)
                        ->exists();

                    if (! $yaRevertido) {
                        $items = $orden->items()->get();
                        /** @var OrdenItem $item */
                        foreach ($items as $item) {
                            if ($item->tipo_item === TipoItem::Producto && $item->producto_id !== null) {
                                $this->recordStockMovementAction->execute($tenantId, $userId, [
                                    'producto_id' => $item->producto_id,
                                    'tipo' => TipoMovimientoStock::AnulacionVenta,
                                    'cantidad' => (float) $item->cantidad,
                                    'origen_type' => Orden::class,
                                    'origen_id' => $orden->id,
                                    'motivo' => "Devolución por anulación de venta {$cobroBloqueado->numero_recibo} (Orden #{$orden->numero_orden}): {$motivo}",
                                ]);
                            }
                        }
                    }
                }

                $orden->estado_operativo = EstadoOperativoOrden::Anulada;
                $orden->estado_pago = EstadoPagoOrden::Anulado;
                $orden->estado_facturacion = EstadoFacturacion::NoFacturado;
                $orden->cliente_facturacion_id = null;
                $orden->acumulado_facturacion_at = null;
                $orden->monto_pagado = 0.0;
                $orden->saldo_pendiente = 0.0;
                $orden->anulacion_motivo = $motivo;
                $orden->anulado_by = $userId;
                $orden->anulado_at = now();
                $orden->save();
            }

            // Recalcular saldo pendiente cacheado del cliente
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

            // Actualizar cabecera del Cobro
            $cobroBloqueado->estado = 'anulado';
            $cobroBloqueado->metodo_devolucion = $metodo->value;
            $cobroBloqueado->referencia_devolucion = $referencia;
            $cobroBloqueado->anulacion_motivo = $motivo;
            $cobroBloqueado->anulado_by = $userId;
            $cobroBloqueado->anulado_at = now();
            $cobroBloqueado->save();

            // Registrar salida en movimientos_caja referenciando la venta y método de devolución
            $numerosOrden = $ordenes->pluck('numero_orden')->filter()->implode(', ');
            $clienteNombre = $cliente?->nombre_razon_social ?? 'Consumidor Final';
            $ordenTexto = $numerosOrden !== '' ? " (Orden #{$numerosOrden})" : '';
            $refTexto = $referencia !== null ? " [Ref: {$referencia}]" : '';
            $concepto = "Devolución venta {$cobroBloqueado->numero_recibo}{$ordenTexto} - {$clienteNombre}{$refTexto} | Motivo: {$motivo}";

            MovimientoCaja::create([
                'tenant_id' => $tenantId,
                'sesion_caja_id' => $sesion->id,
                'tipo' => 'egreso',
                'categoria_movimiento' => 'devolucion_venta',
                'metodo_pago' => $metodo->value,
                'monto' => $monto,
                'concepto' => mb_strimwidth($concepto, 0, 255, '...'),
                'origen_type' => 'cobro',
                'origen_id' => $cobroBloqueado->id,
                'created_by' => $userId,
                'created_at' => now(),
            ]);

            return $cobroBloqueado->load(['cliente', 'metodos', 'imputaciones.orden', 'anulador']);
        });

        $this->profitReportService->invalidateDashboardCache($tenantId);

        return $cobroAnulado;
    }
}
