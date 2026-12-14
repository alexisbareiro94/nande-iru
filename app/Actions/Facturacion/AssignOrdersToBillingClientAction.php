<?php

namespace App\Actions\Facturacion;

use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Models\Cliente;
use App\Models\Orden;
use App\Services\EndOfMonthInvoicingReminderService;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AssignOrdersToBillingClientAction
{
    public function __construct(
        protected EndOfMonthInvoicingReminderService $reminderService
    ) {}

    /**
     * Asigna o remueve el cliente de facturación para acumular 1 o N órdenes sin emitir factura aún.
     *
     * @param  list<int>  $ordenIds
     * @return Collection<int, Orden>
     */
    public function execute(int $tenantId, array $ordenIds, ?int $clienteId): Collection
    {
        $uniqueOrdenIds = array_values(array_unique(array_map('intval', $ordenIds)));
        if (empty($uniqueOrdenIds)) {
            throw new DomainException('Debe seleccionar al menos una orden para actualizar su acumulación.');
        }

        return DB::transaction(function () use ($tenantId, $uniqueOrdenIds, $clienteId): Collection {
            $cliente = null;
            if ($clienteId !== null) {
                $cliente = Cliente::where('tenant_id', $tenantId)
                    ->where('id', $clienteId)
                    ->lockForUpdate()
                    ->first();

                if ($cliente === null) {
                    throw new DomainException('El cliente seleccionado no existe o no pertenece a este taller.');
                }
            }

            /** @var Collection<int, Orden> $ordenes */
            $ordenes = Orden::where('tenant_id', $tenantId)
                ->whereIn('id', $uniqueOrdenIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($ordenes->count() !== count($uniqueOrdenIds)) {
                throw new DomainException('Una o más órdenes seleccionadas no existen o pertenecen a otro comercio.');
            }

            $now = $cliente !== null ? now() : null;

            foreach ($ordenes as $orden) {
                if ($orden->estado_operativo === EstadoOperativoOrden::Anulada) {
                    throw new DomainException("La orden #{$orden->numero_orden} se encuentra anulada y no puede acumularse para facturación.");
                }

                if ($orden->estado_facturacion === EstadoFacturacion::FacturadoTotal) {
                    throw new DomainException("La orden #{$orden->numero_orden} ya fue facturada en su totalidad.");
                }

                $orden->cliente_facturacion_id = $cliente?->id;
                $orden->acumulado_facturacion_at = $now;
                $orden->save();
            }

            $this->reminderService->clearCache($tenantId);

            return $ordenes->load(['cliente', 'clienteFacturacion', 'vehiculo']);
        });
    }
}
