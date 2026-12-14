<?php

namespace App\Actions\Caja;

use App\Actions\Facturacion\ConsolidatePendingInvoiceAction;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\CobroImputacion;
use App\Models\CobroMetodo;
use App\Models\Factura;
use App\Models\MovimientoCaja;
use App\Models\Orden;
use App\Models\SesionCaja;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ProcessCashRegisterPaymentAction
{
    /**
     * Procesa el cobro unificado en caja de una o más órdenes pendientes (o factura consolidada) con desglose por medios de pago.
     *
     * @param array{
     *     sesion_caja_id: int,
     *     cliente_id?: ?int,
     *     orden_ids?: list<int>,
     *     factura_id?: ?int,
     *     metodos_pago: list<array{
     *         metodo_pago: string,
     *         monto: float|int,
     *         referencia_comprobante?: ?string
     *     }>,
     *     observaciones?: ?string
     * } $data
     */
    public function execute(int $tenantId, int $userId, array $data): Cobro
    {
        return DB::transaction(function () use ($tenantId, $userId, $data): Cobro {
            // 1. Validar y bloquear la sesión de caja activa
            /** @var SesionCaja|null $sesion */
            $sesion = SesionCaja::where('tenant_id', $tenantId)
                ->where('id', $data['sesion_caja_id'])
                ->where('estado', EstadoSesionCaja::Abierta)
                ->lockForUpdate()
                ->first();

            if ($sesion === null) {
                throw new DomainException('No hay una sesión de caja abierta válida para procesar el cobro.');
            }

            // 2. Validar y bloquear el cliente (o asignar Consumidor Final si la orden no tiene cliente)
            $clienteId = ! empty($data['cliente_id']) ? (int) $data['cliente_id'] : null;

            if ($clienteId === null && ! empty($data['orden_ids'])) {
                $clienteId = Orden::where('tenant_id', $tenantId)
                    ->whereIn('id', $data['orden_ids'])
                    ->whereNotNull('cliente_id')
                    ->value('cliente_id');
                $clienteId = $clienteId !== null ? (int) $clienteId : null;
            }

            if ($clienteId === null) {
                $consumidorFinal = Cliente::firstOrCreate(
                    [
                        'tenant_id' => $tenantId,
                        'ruc_ci' => '44444401-7',
                    ],
                    [
                        'nombre_razon_social' => 'Consumidor Final / Cliente Ocasional',
                        'permite_cuenta_corriente' => false,
                        'limite_credito' => 0,
                    ]
                );
                $clienteId = $consumidorFinal->id;
            }

            /** @var Cliente|null $cliente */
            $cliente = Cliente::where('tenant_id', $tenantId)
                ->where('id', $clienteId)
                ->lockForUpdate()
                ->first();

            if ($cliente === null) {
                throw new DomainException('El cliente seleccionado no existe.');
            }

            // 3. Resolver y bloquear órdenes en orden ascendente (evita deadlocks en PostgreSQL)
            $facturaId = ! empty($data['factura_id']) ? (int) $data['factura_id'] : null;
            $ordenIds = array_values(array_unique($data['orden_ids'] ?? []));

            if ($facturaId !== null && empty($ordenIds)) {
                /** @var Factura|null $factura */
                $factura = Factura::where('tenant_id', $tenantId)->where('id', $facturaId)->first();
                if ($factura === null) {
                    throw new DomainException('La factura seleccionada no existe.');
                }
                $ordenIds = $factura->ordenes()->pluck('ordenes.id')->all();
            }

            if (empty($ordenIds)) {
                throw new DomainException('Debe seleccionar al menos una orden o factura para cobrar.');
            }

            /** @var Collection<int, Orden> $ordenes */
            $ordenes = Orden::where('tenant_id', $tenantId)
                ->whereIn('id', $ordenIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($ordenes->isEmpty()) {
                throw new DomainException('Las órdenes seleccionadas no existen.');
            }

            // Si se solicita aplicar descuento a la orden en el momento del cobro
            if (! empty($data['descuento']) && $ordenes->count() === 1) {
                $applyDiscountAction = app(ApplyOrderDiscountAction::class);
                $applyDiscountAction->execute($tenantId, $userId, $ordenes->first(), $data['descuento']);
                $ordenes->first()->refresh();
            }

            // Validar que las órdenes no estén anuladas ni totalmente saldadas
            foreach ($ordenes as $ord) {
                if ($ord->estado_operativo === EstadoOperativoOrden::Anulada) {
                    throw new DomainException("La orden #{$ord->numero_orden} se encuentra anulada y no puede cobrarse.");
                }
                if ((float) $ord->saldo_pendiente <= 0) {
                    throw new DomainException("La orden #{$ord->numero_orden} ya no tiene saldo pendiente.");
                }
            }

            // Si el cajero seleccionó "Facturar Ahora", emitimos la Factura preimpresa legal para estas órdenes
            if ($facturaId === null && ($data['tipo_facturacion'] ?? '') === 'facturar_ahora') {
                $consolidateAction = app(ConsolidatePendingInvoiceAction::class);
                $factura = $consolidateAction->execute($tenantId, $userId, [
                    'cliente_id' => $cliente->id,
                    'timbrado' => $data['factura_timbrado'] ?? '',
                    'establecimiento' => $data['factura_establecimiento'] ?? '001',
                    'punto_expedicion' => $data['factura_punto_expedicion'] ?? '001',
                    'numero_factura' => $data['factura_numero'] ?? '',
                    'fecha_emision' => now()->toDateString(),
                    'condicion_venta' => 'contado',
                    'orden_ids' => $ordenIds,
                    'razon_social_impresa' => ! empty($data['factura_razon_social']) ? trim((string) $data['factura_razon_social']) : $cliente->nombre_razon_social,
                    'ruc_ci_impreso' => ! empty($data['factura_ruc_ci']) ? trim((string) $data['factura_ruc_ci']) : ($cliente->ruc_ci ?: '44444401-7'),
                ]);
                $facturaId = $factura->id;
            }

            // 4. Calcular el monto total abonado entre los métodos de pago
            if (empty($data['metodos_pago'])) {
                throw new DomainException('Debe especificar al menos un método de pago.');
            }

            $montoTotalCobrado = 0.0;
            $efectivoTotal = 0.0;
            $otrosTotal = 0.0;

            foreach ($data['metodos_pago'] as $mp) {
                $monto = round((float) $mp['monto'], 2);
                if ($monto <= 0) {
                    throw new DomainException('El monto de cada método de pago debe ser mayor a 0.');
                }
                $montoTotalCobrado += $monto;

                $metodoStr = $mp['metodo_pago'] instanceof MetodoPago
                    ? $mp['metodo_pago']->value
                    : (string) $mp['metodo_pago'];

                if ($metodoStr === MetodoPago::Efectivo->value) {
                    $efectivoTotal += $monto;
                } else {
                    $otrosTotal += $monto;
                }
            }

            $montoTotalCobrado = round($montoTotalCobrado, 2);

            // Validar que el monto cobrado no supere el total adeudado
            $totalSaldoPendiente = round((float) $ordenes->sum('saldo_pendiente'), 2);
            if ($montoTotalCobrado > $totalSaldoPendiente) {
                throw new DomainException("El monto a cobrar ({$montoTotalCobrado} Gs.) no puede superar el saldo pendiente total ({$totalSaldoPendiente} Gs.).");
            }

            // 5. Generar número correlativo de recibo por tenant: REC-YYYYMM-XXXX
            $prefix = 'REC-'.now()->format('Ym').'-';
            $latestRecibo = Cobro::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('numero_recibo', 'like', "{$prefix}%")
                ->orderByDesc('id')
                ->value('numero_recibo');

            $seq = 1;
            if ($latestRecibo && preg_match('/-(\d+)$/', $latestRecibo, $matches)) {
                $seq = ((int) $matches[1]) + 1;
            }
            $numeroRecibo = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

            // 6. Crear cabecera de Cobro
            /** @var Cobro $cobro */
            $cobro = Cobro::create([
                'tenant_id' => $tenantId,
                'sesion_caja_id' => $sesion->id,
                'cliente_id' => $cliente->id,
                'numero_recibo' => $numeroRecibo,
                'fecha_cobro' => now(),
                'monto_total_cobrado' => $montoTotalCobrado,
                'estado' => 'confirmado',
                'observaciones' => isset($data['observaciones']) ? trim((string) $data['observaciones']) : null,
                'created_by' => $userId,
            ]);

            // 7. Registrar desglose por métodos de pago
            foreach ($data['metodos_pago'] as $mp) {
                $montoMetodo = round((float) $mp['monto'], 2);
                $metodoVal = $mp['metodo_pago'] instanceof MetodoPago
                    ? $mp['metodo_pago']->value
                    : (string) $mp['metodo_pago'];

                CobroMetodo::create([
                    'cobro_id' => $cobro->id,
                    'metodo_pago' => $metodoVal,
                    'monto' => $montoMetodo,
                    'referencia_comprobante' => ! empty($mp['referencia_comprobante']) ? trim((string) $mp['referencia_comprobante']) : null,
                ]);
            }

            // 8. Imputar el saldo a las órdenes en orden cronológico
            $montoRestante = $montoTotalCobrado;
            foreach ($ordenes as $orden) {
                if ($montoRestante <= 0) {
                    break;
                }

                $saldo = (float) $orden->saldo_pendiente;
                if ($saldo <= 0) {
                    continue;
                }

                $aImputar = round(min($saldo, $montoRestante), 2);

                $ordenFacturaId = $facturaId ?? DB::table('factura_ordenes')
                    ->where('orden_id', $orden->id)
                    ->value('factura_id');

                CobroImputacion::create([
                    'tenant_id' => $tenantId,
                    'cobro_id' => $cobro->id,
                    'orden_id' => $orden->id,
                    'factura_id' => $ordenFacturaId,
                    'monto_imputado' => $aImputar,
                    'created_at' => now(),
                ]);

                $orden->monto_pagado = round((float) $orden->monto_pagado + $aImputar, 2);
                $orden->saldo_pendiente = max(0.0, round($saldo - $aImputar, 2));
                $orden->estado_pago = $orden->saldo_pendiente <= 0 ? EstadoPagoOrden::Pagado : EstadoPagoOrden::Parcial;
                if ($orden->cliente_id === null) {
                    $orden->cliente_id = $cliente->id;
                }

                // Si estaba finalizada en taller y se completa el pago, pasa a completada
                if ($orden->estado_operativo === EstadoOperativoOrden::FinalizadaTaller && $orden->saldo_pendiente <= 0) {
                    $orden->estado_operativo = EstadoOperativoOrden::Completada;
                }

                $orden->save();
                $montoRestante = round($montoRestante - $aImputar, 2);
            }

            // 9. Actualizar saldo pendiente cacheado del cliente
            if ($cliente->saldo_pendiente_cache !== null) {
                $cliente->saldo_pendiente_cache = max(0.0, round((float) $cliente->saldo_pendiente_cache - $montoTotalCobrado, 2));
                $cliente->save();
            }

            // 10. Asentar movimiento en el libro mayor de la caja
            $metodoPrincipal = count($data['metodos_pago']) === 1
                ? ($data['metodos_pago'][0]['metodo_pago'] instanceof MetodoPago
                    ? $data['metodos_pago'][0]['metodo_pago']->value
                    : (string) $data['metodos_pago'][0]['metodo_pago'])
                : MetodoPago::Mixto->value;

            MovimientoCaja::create([
                'tenant_id' => $tenantId,
                'sesion_caja_id' => $sesion->id,
                'tipo' => 'ingreso',
                'categoria_movimiento' => 'cobro_orden',
                'metodo_pago' => $metodoPrincipal,
                'monto' => $montoTotalCobrado,
                'concepto' => "Cobro {$cobro->numero_recibo} - Cliente: {$cliente->nombre_razon_social}",
                'origen_type' => 'cobro',
                'origen_id' => $cobro->id,
                'created_by' => $userId,
                'created_at' => now(),
            ]);

            // 11. Actualizar saldos acumulados de la sesión de caja
            $sesion->total_ingresos_efectivo = round((float) $sesion->total_ingresos_efectivo + $efectivoTotal, 2);
            $sesion->total_ingresos_otros = round((float) $sesion->total_ingresos_otros + $otrosTotal, 2);
            $sesion->saldo_esperado_efectivo = round(
                (float) $sesion->monto_apertura_efectivo + (float) $sesion->total_ingresos_efectivo - (float) $sesion->total_egresos_efectivo,
                2
            );
            $sesion->save();

            return $cobro->load(['cliente', 'metodos', 'imputaciones.orden', 'sesionCaja.caja']);
        });
    }
}
