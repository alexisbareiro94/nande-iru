<?php

namespace App\Actions\Taller;

use App\Models\Orden;
use App\Models\OrdenItem;
use App\Services\IvaCalculatorService;
use DomainException;
use Illuminate\Support\Facades\DB;

class RemoveOrdenItemAction
{
    public function __construct(
        protected IvaCalculatorService $ivaCalculator
    ) {}

    public function execute(int $tenantId, Orden $orden, OrdenItem $item): void
    {
        if ($item->orden_id !== $orden->id || $item->tenant_id !== $tenantId) {
            throw new DomainException('El ítem no pertenece a la orden especificada.');
        }

        DB::transaction(function () use ($orden, $item): void {
            $item->delete();
            $this->ivaCalculator->recalculateOrderTotals($orden);
        });
    }
}
