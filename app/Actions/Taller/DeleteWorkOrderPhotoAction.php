<?php

namespace App\Actions\Taller;

use App\Models\ArchivoAdjunto;
use App\Models\OrdenTrabajo;
use DomainException;
use Illuminate\Support\Facades\Storage;

class DeleteWorkOrderPhotoAction
{
    public function execute(int $tenantId, OrdenTrabajo $ordenTrabajo, ArchivoAdjunto $archivo): void
    {
        if (
            $archivo->tenant_id !== $tenantId ||
            $archivo->adjuntable_id !== $ordenTrabajo->id ||
            $archivo->adjuntable_type !== OrdenTrabajo::class
        ) {
            throw new DomainException('La fotografía no pertenece a la orden de trabajo especificada.');
        }

        if (Storage::disk('public')->exists($archivo->ruta_storage)) {
            Storage::disk('public')->delete($archivo->ruta_storage);
        }

        $archivo->delete();
    }
}
