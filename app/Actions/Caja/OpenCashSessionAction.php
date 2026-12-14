<?php

namespace App\Actions\Caja;

use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Models\Caja;
use App\Models\MovimientoCaja;
use App\Models\SesionCaja;
use DomainException;
use Illuminate\Support\Facades\DB;

class OpenCashSessionAction
{
    /**
     * Abre una nueva sesión de caja para el cajero autenticado.
     *
     * @param array{
     *     caja_id: int,
     *     monto_apertura_efectivo: float|int,
     *     observaciones?: ?string
     * } $data
     */
    public function execute(int $tenantId, int $userId, array $data): SesionCaja
    {
        return DB::transaction(function () use ($tenantId, $userId, $data): SesionCaja {
            // 1. Validar que el cajero no tenga ya una sesión abierta en el tenant
            $sesionActivaCajero = SesionCaja::where('tenant_id', $tenantId)
                ->where('cajero_user_id', $userId)
                ->where('estado', EstadoSesionCaja::Abierta)
                ->first();

            if ($sesionActivaCajero !== null) {
                throw new DomainException('El usuario ya cuenta con una sesión de caja activa abierta.');
            }

            // 2. Validar que la caja física exista y esté activa
            /** @var Caja|null $caja */
            $caja = Caja::where('tenant_id', $tenantId)
                ->where('id', $data['caja_id'])
                ->where('activa', true)
                ->first();

            if ($caja === null) {
                throw new DomainException('La caja física seleccionada no existe o no se encuentra activa.');
            }

            // 3. Validar que la caja física no esté siendo usada por otra sesión abierta
            $cajaOcupada = SesionCaja::where('tenant_id', $tenantId)
                ->where('caja_id', $caja->id)
                ->where('estado', EstadoSesionCaja::Abierta)
                ->exists();

            if ($cajaOcupada) {
                throw new DomainException("La caja '{$caja->nombre}' ya está siendo utilizada en otra sesión abierta.");
            }

            $montoApertura = max(0.0, round((float) $data['monto_apertura_efectivo'], 2));

            // 4. Crear la sesión de caja
            /** @var SesionCaja $sesion */
            $sesion = SesionCaja::create([
                'tenant_id' => $tenantId,
                'caja_id' => $caja->id,
                'cajero_user_id' => $userId,
                'fecha_apertura' => now(),
                'monto_apertura_efectivo' => $montoApertura,
                'total_ingresos_efectivo' => 0,
                'total_ingresos_otros' => 0,
                'total_egresos_efectivo' => 0,
                'total_egresos_otros' => 0,
                'saldo_esperado_efectivo' => $montoApertura,
                'estado' => EstadoSesionCaja::Abierta,
                'observaciones' => isset($data['observaciones']) ? trim((string) $data['observaciones']) : null,
            ]);

            // 5. Asentar el fondo fijo inicial en movimientos_caja
            if ($montoApertura > 0) {
                MovimientoCaja::create([
                    'tenant_id' => $tenantId,
                    'sesion_caja_id' => $sesion->id,
                    'tipo' => 'ingreso',
                    'categoria_movimiento' => 'aporte_apertura',
                    'metodo_pago' => MetodoPago::Efectivo->value,
                    'monto' => $montoApertura,
                    'concepto' => "Fondo fijo inicial de apertura - {$caja->nombre}",
                    'origen_type' => 'sesion_caja',
                    'origen_id' => $sesion->id,
                    'created_by' => $userId,
                    'created_at' => now(),
                ]);
            }

            return $sesion->load(['caja', 'cajero']);
        });
    }
}
