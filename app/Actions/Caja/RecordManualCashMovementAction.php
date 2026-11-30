<?php

namespace App\Actions\Caja;

use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Models\MovimientoCaja;
use App\Models\SesionCaja;
use DomainException;
use Illuminate\Support\Facades\DB;

class RecordManualCashMovementAction
{
    /**
     * Registra un ingreso o egreso manual de caja (retiros, aportes extraordinarios o gastos menores).
     *
     * @param array{
     *     sesion_caja_id: int,
     *     tipo: string,
     *     categoria_movimiento: string,
     *     monto: float|int,
     *     concepto: string,
     *     metodo_pago?: ?string
     * } $data
     */
    public function execute(int $tenantId, int $userId, array $data): MovimientoCaja
    {
        $monto = round((float) $data['monto'], 2);
        if ($monto <= 0) {
            throw new DomainException('El monto del movimiento debe ser superior a 0.');
        }

        $tipo = strtolower(trim((string) $data['tipo']));
        if (! in_array($tipo, ['ingreso', 'egreso'], true)) {
            throw new DomainException("El tipo de movimiento debe ser 'ingreso' o 'egreso'.");
        }

        $metodo = ! empty($data['metodo_pago'])
            ? ($data['metodo_pago'] instanceof MetodoPago ? $data['metodo_pago']->value : (string) $data['metodo_pago'])
            : MetodoPago::Efectivo->value;

        return DB::transaction(function () use ($tenantId, $userId, $data, $monto, $tipo, $metodo): MovimientoCaja {
            /** @var SesionCaja|null $sesion */
            $sesion = SesionCaja::where('tenant_id', $tenantId)
                ->where('id', $data['sesion_caja_id'])
                ->where('estado', EstadoSesionCaja::Abierta)
                ->lockForUpdate()
                ->first();

            if ($sesion === null) {
                throw new DomainException('No hay una sesión de caja abierta válida para registrar el movimiento.');
            }

            if ($tipo === 'egreso' && $metodo === MetodoPago::Efectivo->value) {
                if ($monto > (float) $sesion->saldo_esperado_efectivo) {
                    throw new DomainException("El monto a retirar ({$monto} Gs.) supera el saldo actual en efectivo ({$sesion->saldo_esperado_efectivo} Gs.).");
                }
                $sesion->total_egresos_efectivo = round((float) $sesion->total_egresos_efectivo + $monto, 2);
            } elseif ($tipo === 'ingreso' && $metodo === MetodoPago::Efectivo->value) {
                $sesion->total_ingresos_efectivo = round((float) $sesion->total_ingresos_efectivo + $monto, 2);
            }

            $sesion->saldo_esperado_efectivo = round(
                (float) $sesion->monto_apertura_efectivo + (float) $sesion->total_ingresos_efectivo - (float) $sesion->total_egresos_efectivo,
                2
            );
            $sesion->save();

            return MovimientoCaja::create([
                'tenant_id' => $tenantId,
                'sesion_caja_id' => $sesion->id,
                'tipo' => $tipo,
                'categoria_movimiento' => trim((string) $data['categoria_movimiento']),
                'metodo_pago' => $metodo,
                'monto' => $monto,
                'concepto' => trim((string) $data['concepto']),
                'origen_type' => 'manual',
                'origen_id' => null,
                'created_by' => $userId,
                'created_at' => now(),
            ]);
        });
    }
}
