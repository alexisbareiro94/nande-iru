<?php

namespace App\Services;

use App\Enums\EstadoOperativoOrden;
use App\Enums\OrigenOrden;
use App\Models\Cliente;
use App\Models\Orden;
use App\Models\OrdenTrabajo;

class PendingWorkOrderDataNotificationService
{
    /**
     * Retorna las órdenes rápidas de taller cuya ficha operativa aún requiere completar datos.
     *
     * @return array{
     *     count: int,
     *     items: list<array{
     *         id: int,
     *         numero_orden: string,
     *         total_general: float,
     *         fecha_emision: string,
     *         cliente_nombre: string,
     *         faltantes: list<string>
     *     }>
     * }|null
     */
    public function getInAppNotification(int $tenantId): ?array
    {
        $baseQuery = Orden::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('origen', OrigenOrden::Taller->value)
            ->where('estado_operativo', '!=', EstadoOperativoOrden::Anulada->value)
            ->whereHas('ordenTrabajo', function ($q): void {
                $q->where('requiere_completar_ficha', true);
            });

        $count = (clone $baseQuery)->count();

        if ($count === 0) {
            return null;
        }

        $ordenes = $baseQuery
            ->with([
                'cliente:id,nombre_razon_social,ruc_ci',
                'ordenTrabajo:id,orden_id,vehiculo_id,tecnico_principal_id,requiere_completar_ficha',
            ])
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $items = [];
        /** @var Orden $orden */
        foreach ($ordenes as $orden) {
            /** @var OrdenTrabajo|null $ordenTrabajo */
            $ordenTrabajo = $orden->ordenTrabajo;
            /** @var Cliente|null $cliente */
            $cliente = $orden->cliente;

            $faltantes = [];
            if ($orden->vehiculo_id === null) {
                $faltantes[] = 'Vehículo';
            }
            if ($ordenTrabajo?->tecnico_principal_id === null) {
                $faltantes[] = 'Técnico';
            }
            if ($cliente === null || $cliente->ruc_ci === '44444401-7') {
                $faltantes[] = 'Cliente';
            }

            $fechaEmisionRaw = $orden->getAttribute('fecha_emision');
            $fechaEmision = $fechaEmisionRaw instanceof \DateTimeInterface
                ? $fechaEmisionRaw->format('d/m/Y H:i')
                : (is_string($fechaEmisionRaw) && $fechaEmisionRaw !== '' ? date('d/m/Y H:i', strtotime($fechaEmisionRaw) ?: 0) : '');

            $items[] = [
                'id' => $orden->id,
                'numero_orden' => $orden->numero_orden,
                'total_general' => (float) $orden->total_general,
                'fecha_emision' => $fechaEmision,
                'cliente_nombre' => $cliente !== null ? $cliente->nombre_razon_social : 'Sin cliente',
                'faltantes' => $faltantes !== [] ? $faltantes : ['Revisar ficha'],
            ];
        }

        return [
            'count' => $count,
            'items' => $items,
        ];
    }
}
