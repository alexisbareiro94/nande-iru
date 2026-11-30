<?php

namespace App\Actions\Caja;

use App\Enums\EstadoSesionCaja;
use App\Models\SesionCaja;
use DomainException;
use Illuminate\Support\Facades\DB;

class CloseCashRegisterAction
{
    /**
     * Realiza el arqueo y cierre formal de una sesión de caja activa.
     *
     * @param array{
     *     saldo_declarado_cierre: float|int,
     *     observaciones?: ?string
     * } $data
     */
    public function execute(int $tenantId, int $userId, SesionCaja $sesion, array $data): SesionCaja
    {
        return DB::transaction(function () use ($tenantId, $sesion, $data): SesionCaja {
            /** @var SesionCaja|null $sesionBloqueada */
            $sesionBloqueada = SesionCaja::where('tenant_id', $tenantId)
                ->where('id', $sesion->id)
                ->where('estado', EstadoSesionCaja::Abierta)
                ->lockForUpdate()
                ->first();

            if ($sesionBloqueada === null) {
                throw new DomainException('La sesión de caja seleccionada no existe o ya se encuentra cerrada.');
            }

            // Recalcular saldo esperado en efectivo para máxima precisión
            $montoApertura = (float) $sesionBloqueada->monto_apertura_efectivo;
            $ingresosEfectivo = (float) $sesionBloqueada->total_ingresos_efectivo;
            $egresosEfectivo = (float) $sesionBloqueada->total_egresos_efectivo;

            $saldoEsperado = round($montoApertura + $ingresosEfectivo - $egresosEfectivo, 2);
            $saldoDeclarado = round((float) $data['saldo_declarado_cierre'], 2);
            $diferencia = round($saldoDeclarado - $saldoEsperado, 2);

            $obs = $sesionBloqueada->observaciones;
            if (! empty($data['observaciones'])) {
                $cierreNote = 'Cierre: '.trim((string) $data['observaciones']);
                $obs = $obs ? "{$obs}\n{$cierreNote}" : $cierreNote;
            }

            $sesionBloqueada->update([
                'saldo_esperado_efectivo' => $saldoEsperado,
                'saldo_declarado_cierre' => $saldoDeclarado,
                'diferencia_arqueo' => $diferencia,
                'fecha_cierre' => now(),
                'estado' => EstadoSesionCaja::Cerrada,
                'observaciones' => $obs,
            ]);

            return $sesionBloqueada->fresh(['caja', 'cajero', 'cobros.metodos', 'movimientos']);
        });
    }
}
