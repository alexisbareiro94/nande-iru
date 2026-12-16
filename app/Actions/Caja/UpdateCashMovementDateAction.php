<?php

namespace App\Actions\Caja;

use App\Models\Cobro;
use App\Models\Concerns\Auditable;
use App\Models\GastoOperativo;
use App\Models\LiquidacionSalario;
use App\Models\MovimientoCaja;
use App\Models\Orden;
use App\Models\PagoProveedor;
use App\Models\User;
use App\Services\ProfitReportService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

class UpdateCashMovementDateAction
{
    public function __construct(
        protected ProfitReportService $profitReportService,
    ) {}

    /**
     * Actualiza la fecha y hora de un movimiento de caja (solo hacia atrás o hasta el momento actual),
     * sincronizando los registros relacionados (cobro, órdenes, gastos, liquidaciones, pagos a proveedores)
     * y registrando obligatoriamente el cambio en Auditoría.
     */
    public function executeForMovement(
        int $tenantId,
        User $admin,
        MovimientoCaja $movimiento,
        Carbon $nuevaFechaHora,
        ?string $motivo = null,
    ): MovimientoCaja {
        $this->guardAdminAndDate($admin, $nuevaFechaHora);

        $localDate = $nuevaFechaHora->toDateString();
        $utcDateTime = $nuevaFechaHora->copy()->setTimezone(config('app.timezone'));

        $movimientoActualizado = DB::transaction(function () use (
            $tenantId,
            $admin,
            $movimiento,
            $utcDateTime,
            $localDate,
            $motivo
        ): MovimientoCaja {
            /** @var MovimientoCaja|null $movBloqueado */
            $movBloqueado = MovimientoCaja::where('tenant_id', $tenantId)
                ->where('id', $movimiento->id)
                ->lockForUpdate()
                ->first();

            if ($movBloqueado === null) {
                throw new DomainException('El movimiento de caja seleccionado no existe.');
            }

            $motivoLimpio = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;
            $sincronizado = [];

            if (in_array($movBloqueado->origen_type, ['cobro', Cobro::class], true) && $movBloqueado->origen_id !== null) {
                /** @var Cobro|null $cobro */
                $cobro = Cobro::where('tenant_id', $tenantId)
                    ->where('id', $movBloqueado->origen_id)
                    ->lockForUpdate()
                    ->first();

                if ($cobro !== null) {
                    if ($movBloqueado->categoria_movimiento === 'devolucion_venta') {
                        $cobro->anulado_at = $utcDateTime;
                        $cobro->save();

                        $this->updateMovementWithAudit(
                            $movBloqueado,
                            $utcDateTime,
                            $admin,
                            $motivoLimpio,
                            ['cobro_anulado_id' => $cobro->id]
                        );
                    } else {
                        $sincronizado = $this->syncCobroAndOrders($tenantId, $cobro, $utcDateTime);

                        $movsCobro = MovimientoCaja::where('tenant_id', $tenantId)
                            ->whereIn('origen_type', ['cobro', Cobro::class])
                            ->where('origen_id', $cobro->id)
                            ->where('categoria_movimiento', 'cobro_orden')
                            ->lockForUpdate()
                            ->get();

                        foreach ($movsCobro as $movRelacionado) {
                            $this->updateMovementWithAudit(
                                $movRelacionado,
                                $utcDateTime,
                                $admin,
                                $motivoLimpio,
                                $sincronizado
                            );
                        }
                    }

                    return $movBloqueado->fresh(['creator:id,name', 'sesionCaja.caja:id,nombre']);
                }
            }

            if (in_array($movBloqueado->origen_type, ['gasto_operativo', GastoOperativo::class], true) && $movBloqueado->origen_id !== null) {
                /** @var GastoOperativo|null $gasto */
                $gasto = GastoOperativo::where('tenant_id', $tenantId)
                    ->where('id', $movBloqueado->origen_id)
                    ->lockForUpdate()
                    ->first();

                if ($gasto !== null) {
                    $gasto->fecha_gasto = $localDate;
                    $gasto->created_at = $utcDateTime;
                    $gasto->save();
                    $sincronizado = ['gasto_operativo_id' => $gasto->id];
                }
            } elseif (in_array($movBloqueado->origen_type, ['liquidacion_salario', LiquidacionSalario::class], true) && $movBloqueado->origen_id !== null) {
                /** @var LiquidacionSalario|null $liquidacion */
                $liquidacion = LiquidacionSalario::where('tenant_id', $tenantId)
                    ->where('id', $movBloqueado->origen_id)
                    ->lockForUpdate()
                    ->first();

                if ($liquidacion !== null) {
                    $liquidacion->fecha_pago = $localDate;
                    $liquidacion->created_at = $utcDateTime;
                    $liquidacion->save();
                    $sincronizado = ['liquidacion_salario_id' => $liquidacion->id];
                }
            } elseif (in_array($movBloqueado->origen_type, ['pago_proveedor', PagoProveedor::class], true) && $movBloqueado->origen_id !== null) {
                /** @var PagoProveedor|null $pago */
                $pago = PagoProveedor::where('tenant_id', $tenantId)
                    ->where('id', $movBloqueado->origen_id)
                    ->lockForUpdate()
                    ->first();

                if ($pago !== null) {
                    $pago->fecha_pago = $localDate;
                    $pago->created_at = $utcDateTime;
                    $pago->save();
                    $sincronizado = ['pago_proveedor_id' => $pago->id];
                }
            }

            $this->updateMovementWithAudit(
                $movBloqueado,
                $utcDateTime,
                $admin,
                $motivoLimpio,
                $sincronizado
            );

            return $movBloqueado->fresh(['creator:id,name', 'sesionCaja.caja:id,nombre']);
        });

        $this->profitReportService->invalidateDashboardCache($tenantId);

        return $movimientoActualizado;
    }

    /**
     * Actualiza la fecha y hora de una venta (Cobro), sincronizando su movimiento de caja y órdenes imputadas.
     */
    public function executeForSale(
        int $tenantId,
        User $admin,
        Cobro $cobro,
        Carbon $nuevaFechaHora,
        ?string $motivo = null,
    ): Cobro {
        $this->guardAdminAndDate($admin, $nuevaFechaHora);

        $utcDateTime = $nuevaFechaHora->copy()->setTimezone(config('app.timezone'));

        $cobroActualizado = DB::transaction(function () use (
            $tenantId,
            $admin,
            $cobro,
            $utcDateTime,
            $motivo
        ): Cobro {
            /** @var Cobro|null $cobroBloqueado */
            $cobroBloqueado = Cobro::where('tenant_id', $tenantId)
                ->where('id', $cobro->id)
                ->lockForUpdate()
                ->first();

            if ($cobroBloqueado === null) {
                throw new DomainException('La venta o recibo seleccionado no existe.');
            }

            $motivoLimpio = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;
            $sincronizado = $this->syncCobroAndOrders($tenantId, $cobroBloqueado, $utcDateTime);

            $movsCobro = MovimientoCaja::where('tenant_id', $tenantId)
                ->whereIn('origen_type', ['cobro', Cobro::class])
                ->where('origen_id', $cobroBloqueado->id)
                ->where('categoria_movimiento', 'cobro_orden')
                ->lockForUpdate()
                ->get();

            foreach ($movsCobro as $mov) {
                $this->updateMovementWithAudit(
                    $mov,
                    $utcDateTime,
                    $admin,
                    $motivoLimpio,
                    $sincronizado
                );
            }

            if ($movsCobro->isEmpty() && $motivoLimpio !== null) {
                Auditable::recordAuditEvent(
                    $cobroBloqueado,
                    'actualizacion',
                    ['motivo' => null],
                    ['motivo' => $motivoLimpio, 'sincronizado' => $sincronizado],
                    $admin->id
                );
            }

            return $cobroBloqueado->fresh();
        });

        $this->profitReportService->invalidateDashboardCache($tenantId);

        return $cobroActualizado;
    }

    private function guardAdminAndDate(User $admin, Carbon $nuevaFechaHora): void
    {
        if (! $admin->isAdmin()) {
            throw new DomainException('Solo un administrador puede modificar fechas de ventas o movimientos de caja.');
        }

        if ($nuevaFechaHora->copy()->setTimezone(config('app.timezone'))->greaterThan(now())) {
            throw new DomainException('La fecha y hora no pueden ser posteriores al momento actual.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function syncCobroAndOrders(int $tenantId, Cobro $cobro, Carbon $utcDateTime): array
    {
        $cobro->loadMissing('imputaciones');

        $cobro->fecha_cobro = $utcDateTime;
        $cobro->created_at = $utcDateTime;
        $cobro->save();

        $ordenIds = $cobro->imputaciones
            ->pluck('orden_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (! empty($ordenIds)) {
            $ordenes = Orden::where('tenant_id', $tenantId)
                ->whereIn('id', $ordenIds)
                ->lockForUpdate()
                ->get();

            foreach ($ordenes as $orden) {
                $orden->fecha_emision = $utcDateTime;
                $orden->save();
            }
        }

        return [
            'cobro_id' => $cobro->id,
            'numero_recibo' => $cobro->numero_recibo,
            'orden_ids' => $ordenIds,
        ];
    }

    /**
     * @param  array<string, mixed>  $sincronizado
     */
    private function updateMovementWithAudit(
        MovimientoCaja $movimiento,
        Carbon $utcDateTime,
        User $admin,
        ?string $motivo,
        array $sincronizado = [],
    ): void {
        $fechaAnterior = $movimiento->created_at?->toIso8601String();

        $movimiento->created_at = $utcDateTime;
        $movimiento->save();

        $valoresNuevos = [
            'created_at' => $utcDateTime->toIso8601String(),
        ];

        if ($motivo !== null) {
            $valoresNuevos['motivo'] = $motivo;
        }

        if (! empty($sincronizado)) {
            $valoresNuevos['sincronizado'] = $sincronizado;
        }

        Auditable::recordAuditEvent(
            $movimiento,
            'actualizacion',
            ['created_at' => $fechaAnterior],
            $valoresNuevos,
            $admin->id
        );
    }
}
