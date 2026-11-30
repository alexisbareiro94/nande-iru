<?php

namespace App\Actions\Gastos;

use App\Enums\EstadoGastoOperativo;
use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Models\GastoOperativo;
use App\Models\MovimientoCaja;
use App\Models\SesionCaja;
use DomainException;
use Illuminate\Support\Facades\DB;

class CancelGastoOperativoAction
{
    /**
     * Anula un gasto operativo registrado y, si corresponde, revierte el egreso en la sesión de caja activa.
     */
    public function execute(int $tenantId, int $userId, GastoOperativo $gasto): GastoOperativo
    {
        return DB::transaction(function () use ($tenantId, $userId, $gasto): GastoOperativo {
            /** @var GastoOperativo|null $gastoBloqueado */
            $gastoBloqueado = GastoOperativo::where('tenant_id', $tenantId)
                ->where('id', $gasto->id)
                ->lockForUpdate()
                ->first();

            if ($gastoBloqueado === null) {
                throw new DomainException('El gasto operativo no existe.');
            }

            $estadoGasto = $gastoBloqueado->estado instanceof EstadoGastoOperativo
                ? $gastoBloqueado->estado
                : EstadoGastoOperativo::tryFrom((string) $gastoBloqueado->estado);

            if ($estadoGasto === EstadoGastoOperativo::Anulado) {
                throw new DomainException('El gasto ya se encuentra anulado.');
            }

            if ($gastoBloqueado->sesion_caja_id !== null) {
                /** @var SesionCaja|null $sesion */
                $sesion = SesionCaja::where('tenant_id', $tenantId)
                    ->where('id', $gastoBloqueado->sesion_caja_id)
                    ->lockForUpdate()
                    ->first();

                $estadoSesion = $sesion?->estado instanceof EstadoSesionCaja
                    ? $sesion->estado
                    : EstadoSesionCaja::tryFrom((string) $sesion?->estado);

                if ($sesion !== null && $estadoSesion === EstadoSesionCaja::Abierta) {
                    $monto = (float) $gastoBloqueado->monto_total;
                    $sesion->total_egresos_efectivo = max(0.0, round((float) $sesion->total_egresos_efectivo - $monto, 2));
                    $sesion->saldo_esperado_efectivo = round(
                        (float) $sesion->monto_apertura_efectivo + (float) $sesion->total_ingresos_efectivo - (float) $sesion->total_egresos_efectivo,
                        2
                    );
                    $sesion->save();

                    MovimientoCaja::create([
                        'tenant_id' => $tenantId,
                        'sesion_caja_id' => $sesion->id,
                        'tipo' => 'ingreso',
                        'categoria_movimiento' => 'reverso_anulacion',
                        'metodo_pago' => MetodoPago::Efectivo->value,
                        'monto' => $monto,
                        'concepto' => "Reverso anulación gasto: {$gastoBloqueado->descripcion}",
                        'origen_type' => 'gasto_operativo',
                        'origen_id' => $gastoBloqueado->id,
                        'created_by' => $userId,
                        'created_at' => now(),
                    ]);
                }
            }

            $gastoBloqueado->forceFill(['estado' => EstadoGastoOperativo::Anulado])->save();

            return $gastoBloqueado->load(['categoria', 'proveedor', 'sesionCaja']);
        });
    }
}
