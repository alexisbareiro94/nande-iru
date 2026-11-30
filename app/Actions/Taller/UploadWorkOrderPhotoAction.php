<?php

namespace App\Actions\Taller;

use App\Enums\EtapaFotoOrden;
use App\Models\ArchivoAdjunto;
use App\Models\OrdenTrabajo;
use DomainException;
use Illuminate\Http\UploadedFile;

class UploadWorkOrderPhotoAction
{
    /**
     * Sube y registra una fotografía clasificada por etapa operativa en la orden de trabajo.
     */
    public function execute(
        int $tenantId,
        int $userId,
        OrdenTrabajo $ordenTrabajo,
        UploadedFile $file,
        string $categoriaArchivo
    ): ArchivoAdjunto {
        $etapa = EtapaFotoOrden::tryFrom($categoriaArchivo);
        if ($etapa === null) {
            throw new DomainException('La categoría de fotografía debe ser ingreso, proceso o egreso.');
        }

        $folder = "adjuntos/{$tenantId}/taller";
        $path = $file->store($folder, 'public');

        if (! $path) {
            throw new DomainException('No se pudo guardar la fotografía en el almacenamiento.');
        }

        return ArchivoAdjunto::create([
            'tenant_id' => $tenantId,
            'adjuntable_type' => OrdenTrabajo::class,
            'adjuntable_id' => $ordenTrabajo->id,
            'categoria_archivo' => $etapa->value,
            'ruta_storage' => $path,
            'nombre_original' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType() ?: 'image/jpeg',
            'peso_bytes' => $file->getSize(),
            'created_by' => $userId,
            'created_at' => now(),
        ]);
    }
}
