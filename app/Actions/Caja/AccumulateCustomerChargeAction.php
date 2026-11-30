<?php

namespace App\Actions\Caja;

use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Models\Cliente;
use App\Models\Orden;
use DomainException;
use Illuminate\Support\Facades\DB;

class AccumulateCustomerChargeAction
{
    /**
     * Devenga una orden impaga a la cuenta corriente del cliente si este cuenta con crédito habilitado.
     */
    public function execute(int $tenantId, int $userId, Orden $orden): Orden
    {
        return DB::transaction(function () use ($tenantId, $orden): Orden {
            /** @var Orden|null $ordenBloqueada */
            $ordenBloqueada = Orden::where('tenant_id', $tenantId)
                ->where('id', $orden->id)
                ->lockForUpdate()
                ->first();

            if ($ordenBloqueada === null) {
                throw new DomainException('La orden seleccionada no existe.');
            }

            if ($ordenBloqueada->estado_operativo === EstadoOperativoOrden::Anulada) {
                throw new DomainException('No se puede acumular en cuenta una orden que ha sido anulada.');
            }

            $saldo = (float) $ordenBloqueada->saldo_pendiente;
            if ($saldo <= 0) {
                throw new DomainException('La orden ya no posee saldo pendiente para acumular en cuenta.');
            }

            /** @var Cliente|null $cliente */
            $cliente = Cliente::where('tenant_id', $tenantId)
                ->where('id', $ordenBloqueada->cliente_id)
                ->lockForUpdate()
                ->first();

            if ($cliente === null) {
                throw new DomainException('La orden no posee un cliente válido asignado.');
            }

            if (! $cliente->permite_cuenta_corriente) {
                throw new DomainException("El cliente '{$cliente->nombre_razon_social}' no tiene habilitada la cuenta corriente para compras a crédito.");
            }

            $limite = (float) $cliente->limite_credito;
            $saldoActual = (float) ($cliente->saldo_pendiente_cache ?? 0);
            if ($limite > 0 && round($saldoActual + $saldo, 2) > $limite) {
                $exceso = round(($saldoActual + $saldo) - $limite, 2);
                throw new DomainException("El nuevo saldo supera el límite de crédito del cliente en {$exceso} Gs. (Límite: {$limite} Gs. / Deuda acumulada resultante: ".($saldoActual + $saldo).' Gs.).');
            }

            $ordenBloqueada->estado_pago = EstadoPagoOrden::AcumuladoCuenta;
            if ($ordenBloqueada->estado_operativo === EstadoOperativoOrden::FinalizadaTaller) {
                $ordenBloqueada->estado_operativo = EstadoOperativoOrden::Completada;
            }
            $ordenBloqueada->save();

            $cliente->saldo_pendiente_cache = round($saldoActual + $saldo, 2);
            $cliente->save();

            return $ordenBloqueada->load(['cliente', 'vehiculo', 'items']);
        });
    }
}
