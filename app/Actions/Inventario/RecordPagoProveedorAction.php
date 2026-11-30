<?php

namespace App\Actions\Inventario;

use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Models\Compra;
use App\Models\MovimientoCaja;
use App\Models\PagoProveedor;
use App\Models\Proveedor;
use App\Models\SesionCaja;
use DomainException;
use Illuminate\Support\Facades\DB;

class RecordPagoProveedorAction
{
    /**
     * Registra un pago emitido a un proveedor, imputándolo a una compra a crédito
     * o al saldo de cuenta corriente, debitando opcionalmente la sesión de caja chica
     * activa si el pago fue en efectivo.
     *
     * @param array{
     *     proveedor_id: int,
     *     compra_id?: ?int,
     *     monto: float|int,
     *     fecha_pago: string,
     *     metodo_pago: string|MetodoPago,
     *     numero_recibo?: ?string,
     *     referencia?: ?string,
     *     banco_origen?: ?string,
     *     cuenta_origen?: ?string,
     *     observaciones?: ?string,
     *     pagar_con_caja?: bool,
     *     sesion_caja_id?: ?int
     * } $data
     *
     * @throws DomainException
     */
    public function execute(int $tenantId, int $userId, array $data): PagoProveedor
    {
        $monto = round((float) $data['monto'], 2);
        if ($monto <= 0) {
            throw new DomainException('El monto a abonar al proveedor debe ser mayor a 0.');
        }

        $metodoPago = $data['metodo_pago'] instanceof MetodoPago
            ? $data['metodo_pago']->value
            : (string) $data['metodo_pago'];

        $pagarConCaja = (bool) ($data['pagar_con_caja'] ?? false) || ! empty($data['sesion_caja_id']);

        return DB::transaction(function () use ($tenantId, $userId, $data, $monto, $metodoPago, $pagarConCaja): PagoProveedor {
            /** @var Proveedor|null $proveedor */
            $proveedor = Proveedor::where('id', $data['proveedor_id'])
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();

            if ($proveedor === null) {
                throw new DomainException('El proveedor seleccionado no existe en su empresa.');
            }

            /** @var Compra|null $compra */
            $compra = null;
            if (! empty($data['compra_id'])) {
                $compra = Compra::where('id', $data['compra_id'])
                    ->where('tenant_id', $tenantId)
                    ->lockForUpdate()
                    ->first();

                if ($compra === null) {
                    throw new DomainException('La factura de compra seleccionada no existe.');
                }

                if ((int) $compra->proveedor_id !== (int) $proveedor->id) {
                    throw new DomainException('La factura de compra no pertenece al proveedor seleccionado.');
                }

                if ($compra->estado === 'anulada') {
                    throw new DomainException('No se pueden aplicar pagos a una factura de compra anulada.');
                }

                $saldoCompra = (float) $compra->saldo_pendiente;
                if ($saldoCompra <= 0) {
                    throw new DomainException("La factura {$compra->nro_factura_compra} ya se encuentra totalmente saldada.");
                }

                if ($monto > $saldoCompra) {
                    throw new DomainException(
                        'El monto a pagar (Gs. '.number_format($monto, 0, ',', '.').') excede el saldo pendiente de la factura (Gs. '.number_format($saldoCompra, 0, ',', '.').').'
                    );
                }

                // Actualizar compra
                $compra->monto_pagado = round((float) $compra->monto_pagado + $monto, 2);
                $compra->saldo_pendiente = max(0.0, round($saldoCompra - $monto, 2));
                $compra->estado_pago = $compra->saldo_pendiente <= 0 ? 'pagado' : 'parcial';
                $compra->save();
            } else {
                // Pago libre a cuenta corriente: imputar FIFO a las facturas a crédito pendientes
                $montoRestante = $monto;
                $comprasPendientes = Compra::where('tenant_id', $tenantId)
                    ->where('proveedor_id', $proveedor->id)
                    ->where('condicion_compra', 'credito')
                    ->where('estado', '!=', 'anulada')
                    ->where('saldo_pendiente', '>', 0)
                    ->orderBy('fecha_vencimiento')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($comprasPendientes as $cp) {
                    if ($montoRestante <= 0) {
                        break;
                    }

                    $saldoCp = (float) $cp->saldo_pendiente;
                    $abono = min($montoRestante, $saldoCp);

                    $cp->monto_pagado = round((float) $cp->monto_pagado + $abono, 2);
                    $cp->saldo_pendiente = max(0.0, round($saldoCp - $abono, 2));
                    $cp->estado_pago = $cp->saldo_pendiente <= 0 ? 'pagado' : 'parcial';
                    $cp->save();

                    $montoRestante = round($montoRestante - $abono, 2);
                }
            }

            // Actualizar saldo pendiente acumulado en el proveedor
            $proveedor->saldo_pendiente_cache = max(0.0, round((float) $proveedor->saldo_pendiente_cache - $monto, 2));
            $proveedor->save();

            // Manejo de egreso de caja si se paga en efectivo desde caja chica
            /** @var SesionCaja|null $sesion */
            $sesion = null;
            if ($pagarConCaja && $metodoPago === MetodoPago::Efectivo->value) {
                $sesionQuery = SesionCaja::where('tenant_id', $tenantId)
                    ->where('estado', EstadoSesionCaja::Abierta);

                if (! empty($data['sesion_caja_id'])) {
                    $sesionQuery->where('id', $data['sesion_caja_id']);
                } else {
                    $sesionQuery->where('cajero_user_id', $userId);
                }

                $sesion = $sesionQuery->lockForUpdate()->first();

                // Si el usuario actual no tiene caja abierta, buscar cualquier caja abierta del tenant
                if ($sesion === null && empty($data['sesion_caja_id'])) {
                    $sesion = SesionCaja::where('tenant_id', $tenantId)
                        ->where('estado', EstadoSesionCaja::Abierta)
                        ->lockForUpdate()
                        ->first();
                }

                if ($sesion === null) {
                    throw new DomainException('No hay una sesión de caja chica abierta para debitar el pago en efectivo.');
                }

                $saldoDisponibleCaja = (float) $sesion->saldo_esperado_efectivo;
                if ($monto > $saldoDisponibleCaja) {
                    throw new DomainException(
                        'La sesión de caja no cuenta con saldo en efectivo suficiente (Disponible: Gs. '.number_format($saldoDisponibleCaja, 0, ',', '.').').'
                    );
                }

                $sesion->total_egresos_efectivo = round((float) $sesion->total_egresos_efectivo + $monto, 2);
                $sesion->saldo_esperado_efectivo = round(
                    (float) $sesion->monto_apertura_efectivo + (float) $sesion->total_ingresos_efectivo - (float) $sesion->total_egresos_efectivo,
                    2
                );
                $sesion->save();
            }

            // Generar número de recibo secuencial si no se proveyó
            $numeroRecibo = ! empty($data['numero_recibo'])
                ? trim($data['numero_recibo'])
                : 'OP-'.date('Ym').'-'.str_pad((string) (PagoProveedor::where('tenant_id', $tenantId)->count() + 1), 4, '0', STR_PAD_LEFT);

            /** @var PagoProveedor $pago */
            $pago = PagoProveedor::create([
                'tenant_id' => $tenantId,
                'proveedor_id' => $proveedor->id,
                'compra_id' => $compra?->id,
                'numero_recibo' => $numeroRecibo,
                'fecha_pago' => $data['fecha_pago'],
                'metodo_pago' => $metodoPago,
                'monto' => $monto,
                'referencia' => isset($data['referencia']) ? trim((string) $data['referencia']) : null,
                'banco_origen' => isset($data['banco_origen']) ? trim((string) $data['banco_origen']) : null,
                'cuenta_origen' => isset($data['cuenta_origen']) ? trim((string) $data['cuenta_origen']) : null,
                'sesion_caja_id' => $sesion?->id,
                'observaciones' => isset($data['observaciones']) ? trim((string) $data['observaciones']) : null,
                'estado' => 'confirmado',
                'created_by' => $userId,
            ]);

            // Asentar movimiento en Kardex de caja si correspondió
            if ($sesion !== null) {
                MovimientoCaja::create([
                    'tenant_id' => $tenantId,
                    'sesion_caja_id' => $sesion->id,
                    'tipo' => 'egreso',
                    'categoria_movimiento' => 'pago_proveedor',
                    'metodo_pago' => MetodoPago::Efectivo->value,
                    'monto' => $monto,
                    'concepto' => "Pago Proveedor {$proveedor->razon_social} (Recibo {$numeroRecibo})".($compra ? " - Factura {$compra->nro_factura_compra}" : ''),
                    'origen_type' => 'pago_proveedor',
                    'origen_id' => $pago->id,
                    'created_by' => $userId,
                    'created_at' => now(),
                ]);
            }

            return $pago->load(['proveedor', 'compra', 'creator', 'sesionCaja']);
        });
    }
}
