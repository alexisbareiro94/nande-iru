<?php

namespace App\Actions\Liquidaciones;

use App\Enums\CargoEmpleado;
use App\Enums\EstadoOperativoOrden;
use App\Enums\TipoItem;
use App\Enums\TipoLiquidacionSalario;
use App\Models\Empleado;
use App\Models\LiquidacionSalario;
use App\Models\Orden;
use App\Models\OrdenItem;
use Carbon\Carbon;
use DomainException;

class CalculateEmployeeCommissionAction
{
    /**
     * Calcula las comisiones devengadas y pendientes de un técnico en un periodo específico.
     *
     * @return array{
     *     empleado: array{
     *         id: int,
     *         nombre_completo: string,
     *         cargo: string,
     *         porcentaje_comision: float
     *     },
     *     periodo: array{
     *         anio: int,
     *         mes: int
     *     },
     *     cantidad_servicios: int,
     *     total_servicios_bruto: float,
     *     total_servicios_neto: float,
     *     comision_generada: float,
     *     comision_pagada: float,
     *     comision_pendiente: float,
     *     servicios: list<array{
     *         id: int,
     *         numero_orden: string,
     *         fecha: string,
     *         descripcion: string,
     *         cantidad: float,
     *         precio_unitario: float,
     *         subtotal_neto: float,
     *         comision_item: float
     *     }>
     * }
     */
    public function execute(int $tenantId, int $empleadoId, int $periodoAnio, int $periodoMes): array
    {
        /** @var Empleado|null $empleado */
        $empleado = Empleado::where('tenant_id', $tenantId)
            ->where('id', $empleadoId)
            ->first();

        if ($empleado === null) {
            throw new DomainException('El empleado seleccionado no existe.');
        }

        $startDate = Carbon::create($periodoAnio, $periodoMes, 1)->startOfMonth();
        $endDate = Carbon::create($periodoAnio, $periodoMes, 1)->endOfMonth();

        $items = OrdenItem::query()
            ->where('tenant_id', $tenantId)
            ->where('tecnico_ejecutor_id', $empleado->id)
            ->where('tipo_item', TipoItem::Servicio)
            ->whereHas('orden', function ($q) use ($startDate, $endDate): void {
                $q->whereBetween('fecha_emision', [$startDate, $endDate])
                    ->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada);
            })
            ->with('orden:id,numero_orden,fecha_emision')
            ->orderByDesc('id')
            ->get();

        $porcentaje = (float) $empleado->porcentaje_comision;
        $totalBruto = 0.0;
        $totalNeto = 0.0;
        $serviciosDetalle = [];

        foreach ($items as $item) {
            $neto = (float) $item->subtotal_neto_sin_iva;
            $bruto = (float) $item->subtotal_bruto;
            $comisionItem = round($neto * ($porcentaje / 100), 2);

            $totalBruto += $bruto;
            $totalNeto += $neto;

            /** @var Orden|null $orden */
            $orden = $item->orden;

            $serviciosDetalle[] = [
                'id' => (int) $item->id,
                'numero_orden' => $orden !== null ? (string) $orden->numero_orden : 'N/A',
                'fecha' => $orden !== null && $orden->fecha_emision !== null ? Carbon::parse($orden->fecha_emision)->format('Y-m-d') : '',
                'descripcion' => (string) $item->descripcion_historica,
                'cantidad' => (float) $item->cantidad,
                'precio_unitario' => (float) $item->precio_final_unitario,
                'subtotal_neto' => $neto,
                'comision_item' => $comisionItem,
            ];
        }

        $comisionGenerada = round($totalNeto * ($porcentaje / 100), 2);

        $comisionPagada = (float) LiquidacionSalario::where('tenant_id', $tenantId)
            ->where('empleado_id', $empleado->id)
            ->where('periodo_anio', $periodoAnio)
            ->where('periodo_mes', $periodoMes)
            ->where('tipo', TipoLiquidacionSalario::Comision)
            ->sum('monto');

        $comisionPendiente = max(0.0, round($comisionGenerada - $comisionPagada, 2));

        $cargoLabel = $empleado->cargo instanceof CargoEmpleado
            ? $empleado->cargo->label()
            : ($empleado->cargo ? CargoEmpleado::tryFrom((string) $empleado->cargo)?->label() ?? (string) $empleado->cargo : 'Personal');

        return [
            'empleado' => [
                'id' => $empleado->id,
                'nombre_completo' => $empleado->nombre_completo,
                'cargo' => $cargoLabel,
                'porcentaje_comision' => $porcentaje,
            ],
            'periodo' => [
                'anio' => $periodoAnio,
                'mes' => $periodoMes,
            ],
            'cantidad_servicios' => count($serviciosDetalle),
            'total_servicios_bruto' => round($totalBruto, 2),
            'total_servicios_neto' => round($totalNeto, 2),
            'comision_generada' => $comisionGenerada,
            'comision_pagada' => round($comisionPagada, 2),
            'comision_pendiente' => $comisionPendiente,
            'servicios' => $serviciosDetalle,
        ];
    }
}
