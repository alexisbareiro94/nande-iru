<?php

namespace App\Actions\Facturacion;

use App\Enums\EstadoFacturacion;
use App\Models\Factura;
use DomainException;
use Illuminate\Support\Facades\DB;

class VoidInvoiceAction
{
    /**
     * Anula una factura emitida y revierte el estado de facturación de las órdenes vinculadas.
     */
    public function execute(int $tenantId, int $userId, Factura $factura): Factura
    {
        return DB::transaction(function () use ($tenantId, $factura): Factura {
            /** @var Factura|null $facturaBloqueada */
            $facturaBloqueada = Factura::where('tenant_id', $tenantId)
                ->where('id', $factura->id)
                ->lockForUpdate()
                ->first();

            if ($facturaBloqueada === null) {
                throw new DomainException('La factura seleccionada no existe.');
            }

            if ($facturaBloqueada->estado === 'anulada') {
                throw new DomainException('La factura ya se encuentra anulada.');
            }

            // Revertir el estado de facturación de las órdenes vinculadas
            foreach ($facturaBloqueada->ordenes as $orden) {
                $orden->estado_facturacion = EstadoFacturacion::NoFacturado;
                $orden->save();
            }

            $facturaBloqueada->estado = 'anulada';
            $facturaBloqueada->save();

            return $facturaBloqueada->load(['cliente', 'items', 'ordenes']);
        });
    }
}
