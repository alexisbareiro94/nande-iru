<?php

namespace App\Actions\Clientes;

use App\Enums\EstadoOperativoOrden;
use App\Models\Cliente;
use App\Models\Orden;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GetClienteResumenConsumoAction
{
    /**
     * Obtiene las métricas agregadas de visitas y consumo de un cliente específico,
     * junto con el historial paginado de sus órdenes (opcionalmente filtrado por fechas).
     *
     * @return array{
     *     resumen_consumo: array{
     *         total_visitas: int,
     *         ordenes_completadas: int,
     *         ordenes_anuladas: int,
     *         total_gastado: float,
     *         total_pagado: float,
     *         saldo_pendiente_periodo: float,
     *         ticket_promedio: float,
     *         primera_visita: ?string,
     *         ultima_visita: ?string
     *     },
     *     ordenes_historial: LengthAwarePaginator<int, Orden>,
     *     filtros_consumo: array{
     *         fecha_desde: ?string,
     *         fecha_hasta: ?string
     *     }
     * }
     */
    public function execute(Cliente $cliente, ?string $fechaDesde = null, ?string $fechaHasta = null, int $perPage = 10): array
    {
        $baseQuery = Orden::query()
            ->where('tenant_id', $cliente->tenant_id)
            ->where('cliente_id', $cliente->id);

        if ($fechaDesde !== null && $fechaDesde !== '') {
            $baseQuery->where('fecha_emision', '>=', Carbon::parse($fechaDesde)->startOfDay());
        }

        if ($fechaHasta !== null && $fechaHasta !== '') {
            $baseQuery->where('fecha_emision', '<=', Carbon::parse($fechaHasta)->endOfDay());
        }

        $anulada = EstadoOperativoOrden::Anulada->value;
        $completada = EstadoOperativoOrden::Completada->value;

        /** @var object{
         *     total_visitas: int|string|null,
         *     ordenes_completadas: int|string|null,
         *     ordenes_anuladas: int|string|null,
         *     total_gastado: float|int|string|null,
         *     total_pagado: float|int|string|null,
         *     saldo_pendiente_periodo: float|int|string|null,
         *     primera_visita: ?string,
         *     ultima_visita: ?string
         * }|null $aggregates
         */
        $aggregates = (clone $baseQuery)
            ->toBase()
            ->selectRaw('COUNT(CASE WHEN estado_operativo != ? THEN 1 END) as total_visitas', [$anulada])
            ->selectRaw('COUNT(CASE WHEN estado_operativo = ? THEN 1 END) as ordenes_completadas', [$completada])
            ->selectRaw('COUNT(CASE WHEN estado_operativo = ? THEN 1 END) as ordenes_anuladas', [$anulada])
            ->selectRaw('COALESCE(SUM(CASE WHEN estado_operativo != ? THEN total_general ELSE 0 END), 0) as total_gastado', [$anulada])
            ->selectRaw('COALESCE(SUM(CASE WHEN estado_operativo != ? THEN monto_pagado ELSE 0 END), 0) as total_pagado', [$anulada])
            ->selectRaw('COALESCE(SUM(CASE WHEN estado_operativo != ? THEN saldo_pendiente ELSE 0 END), 0) as saldo_pendiente_periodo', [$anulada])
            ->selectRaw('MIN(CASE WHEN estado_operativo != ? THEN fecha_emision END) as primera_visita', [$anulada])
            ->selectRaw('MAX(CASE WHEN estado_operativo != ? THEN fecha_emision END) as ultima_visita', [$anulada])
            ->first();

        $totalVisitas = (int) ($aggregates->total_visitas ?? 0);
        $ordenesCompletadas = (int) ($aggregates->ordenes_completadas ?? 0);
        $ordenesAnuladas = (int) ($aggregates->ordenes_anuladas ?? 0);
        $totalGastado = round((float) ($aggregates->total_gastado ?? 0), 2);
        $totalPagado = round((float) ($aggregates->total_pagado ?? 0), 2);
        $saldoPendientePeriodo = round((float) ($aggregates->saldo_pendiente_periodo ?? 0), 2);
        $ticketPromedio = $totalVisitas > 0 ? round($totalGastado / $totalVisitas, 2) : 0.0;

        $ordenesHistorial = (clone $baseQuery)
            ->select([
                'id',
                'numero_orden',
                'cliente_id',
                'vehiculo_id',
                'origen',
                'fecha_emision',
                'estado_operativo',
                'estado_pago',
                'estado_facturacion',
                'total_general',
                'monto_pagado',
                'saldo_pendiente',
                'observaciones',
            ])
            ->with([
                'vehiculo:id,patente,modelo,marca_id',
                'vehiculo.marca:id,nombre',
            ])
            ->withCount('items')
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'ordenes_page')
            ->withQueryString();

        return [
            'resumen_consumo' => [
                'total_visitas' => $totalVisitas,
                'ordenes_completadas' => $ordenesCompletadas,
                'ordenes_anuladas' => $ordenesAnuladas,
                'total_gastado' => $totalGastado,
                'total_pagado' => $totalPagado,
                'saldo_pendiente_periodo' => $saldoPendientePeriodo,
                'ticket_promedio' => $ticketPromedio,
                'primera_visita' => $aggregates?->primera_visita
                    ? Carbon::parse($aggregates->primera_visita)->format('d/m/Y H:i')
                    : null,
                'ultima_visita' => $aggregates?->ultima_visita
                    ? Carbon::parse($aggregates->ultima_visita)->format('d/m/Y H:i')
                    : null,
            ],
            'ordenes_historial' => $ordenesHistorial,
            'filtros_consumo' => [
                'fecha_desde' => $fechaDesde !== '' ? $fechaDesde : null,
                'fecha_hasta' => $fechaHasta !== '' ? $fechaHasta : null,
            ],
        ];
    }
}
