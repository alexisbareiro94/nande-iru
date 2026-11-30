<?php

namespace App\Actions\Liquidaciones;

use App\Enums\EstadoSesionCaja;
use App\Enums\MetodoPago;
use App\Enums\TipoLiquidacionSalario;
use App\Models\Empleado;
use App\Models\LiquidacionSalario;
use App\Models\MovimientoCaja;
use App\Models\SesionCaja;
use DomainException;
use Illuminate\Support\Facades\DB;

class RecordLiquidacionSalarioAction
{
    /**
     * Registra una liquidación de salario, adelanto o comisión y, opcionalmente, descuenta el efectivo de la caja chica.
     *
     * @param array{
     *     empleado_id: int,
     *     periodo_anio: int,
     *     periodo_mes: int,
     *     tipo: string|TipoLiquidacionSalario,
     *     fecha_pago: string,
     *     monto: float|int|string,
     *     metodo_pago: string|MetodoPago,
     *     sesion_caja_id?: ?int,
     *     pagar_con_caja_chica?: bool,
     *     observaciones?: ?string
     * } $data
     */
    public function execute(int $tenantId, int $userId, array $data): LiquidacionSalario
    {
        $monto = round((float) $data['monto'], 2);
        if ($monto <= 0) {
            throw new DomainException('El monto a liquidar debe ser superior a 0.');
        }

        /** @var Empleado|null $empleado */
        $empleado = Empleado::where('tenant_id', $tenantId)
            ->where('id', $data['empleado_id'])
            ->first();

        if ($empleado === null) {
            throw new DomainException('El empleado seleccionado no existe.');
        }

        if (! $empleado->activo) {
            throw new DomainException('No se pueden registrar pagos a un empleado inactivo.');
        }

        $periodoAnio = (int) $data['periodo_anio'];
        $periodoMes = (int) $data['periodo_mes'];
        if ($periodoMes < 1 || $periodoMes > 12) {
            throw new DomainException('El mes del periodo debe estar comprendido entre 1 y 12.');
        }

        $tipo = $data['tipo'] instanceof TipoLiquidacionSalario
            ? $data['tipo']
            : TipoLiquidacionSalario::from((string) $data['tipo']);

        $metodoPago = $data['metodo_pago'] instanceof MetodoPago
            ? $data['metodo_pago']->value
            : (string) $data['metodo_pago'];

        $pagarConCaja = (bool) ($data['pagar_con_caja_chica'] ?? false) || ! empty($data['sesion_caja_id']);

        return DB::transaction(function () use (
            $tenantId,
            $userId,
            $data,
            $empleado,
            $monto,
            $periodoAnio,
            $periodoMes,
            $tipo,
            $metodoPago,
            $pagarConCaja
        ): LiquidacionSalario {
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

                if ($sesion === null && empty($data['sesion_caja_id'])) {
                    $sesion = SesionCaja::where('tenant_id', $tenantId)
                        ->where('estado', EstadoSesionCaja::Abierta)
                        ->lockForUpdate()
                        ->first();
                }

                if ($sesion === null) {
                    throw new DomainException('No hay una sesión de caja chica abierta para debitar el pago de salario en efectivo.');
                }

                if ($monto > (float) $sesion->saldo_esperado_efectivo) {
                    throw new DomainException("El importe del pago ({$monto} Gs.) excede el saldo en efectivo de la caja ({$sesion->saldo_esperado_efectivo} Gs.).");
                }

                $sesion->total_egresos_efectivo = round((float) $sesion->total_egresos_efectivo + $monto, 2);
                $sesion->saldo_esperado_efectivo = round(
                    (float) $sesion->monto_apertura_efectivo + (float) $sesion->total_ingresos_efectivo - (float) $sesion->total_egresos_efectivo,
                    2
                );
                $sesion->save();
            }

            $liquidacion = LiquidacionSalario::create([
                'tenant_id' => $tenantId,
                'empleado_id' => $empleado->id,
                'sesion_caja_id' => $sesion?->id,
                'periodo_anio' => $periodoAnio,
                'periodo_mes' => $periodoMes,
                'tipo' => $tipo,
                'fecha_pago' => $data['fecha_pago'],
                'monto' => $monto,
                'metodo_pago' => $metodoPago,
                'observaciones' => ! empty($data['observaciones']) ? trim((string) $data['observaciones']) : null,
                'created_by' => $userId,
            ]);

            if ($sesion !== null) {
                MovimientoCaja::create([
                    'tenant_id' => $tenantId,
                    'sesion_caja_id' => $sesion->id,
                    'tipo' => 'egreso',
                    'categoria_movimiento' => 'pago_salario',
                    'metodo_pago' => MetodoPago::Efectivo->value,
                    'monto' => $monto,
                    'concepto' => "Pago {$tipo->label()} - {$empleado->nombre_completo} ({$periodoMes}/{$periodoAnio})",
                    'origen_type' => 'liquidacion_salario',
                    'origen_id' => $liquidacion->id,
                    'created_by' => $userId,
                    'created_at' => now(),
                ]);
            }

            return $liquidacion->load(['empleado', 'sesionCaja', 'creator']);
        });
    }
}
