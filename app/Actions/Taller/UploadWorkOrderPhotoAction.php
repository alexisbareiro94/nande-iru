<?php

namespace App\Actions\Taller;

use App\Enums\EtapaFotoOrden;
use App\Models\ArchivoAdjunto;
use App\Models\OrdenTrabajo;
use DomainException;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadWorkOrderPhotoAction
{
    private const MAX_DIMENSION = 1280;

    private const WEBP_QUALITY = 70;

    private const JPEG_QUALITY = 72;

    /**
     * Sube, comprime y registra una fotografía clasificada por etapa operativa en la orden de trabajo.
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
        $compressed = $this->compressImage($file);

        if ($compressed !== null) {
            $path = "{$folder}/".Str::random(40).".{$compressed['extension']}";

            if (! Storage::disk('public')->put($path, $compressed['contents'])) {
                throw new DomainException('No se pudo guardar la fotografía en el almacenamiento.');
            }

            $mimeType = $compressed['mime_type'];
            $pesoBytes = strlen($compressed['contents']);
        } else {
            $path = $file->store($folder, 'public');

            if (! $path) {
                throw new DomainException('No se pudo guardar la fotografía en el almacenamiento.');
            }

            $mimeType = $file->getClientMimeType() ?: 'image/jpeg';
            $pesoBytes = (int) $file->getSize();
        }

        return ArchivoAdjunto::create([
            'tenant_id' => $tenantId,
            'adjuntable_type' => OrdenTrabajo::class,
            'adjuntable_id' => $ordenTrabajo->id,
            'categoria_archivo' => $etapa->value,
            'ruta_storage' => $path,
            'nombre_original' => $file->getClientOriginalName(),
            'mime_type' => $mimeType,
            'peso_bytes' => $pesoBytes,
            'created_by' => $userId,
            'created_at' => now(),
        ]);
    }

    /**
     * Redimensiona y recomprime la imagen a WebP (o JPEG) para minimizar el peso en disco.
     *
     * @return array{contents: string, extension: string, mime_type: string}|null
     */
    private function compressImage(UploadedFile $file): ?array
    {
        $realPath = $file->getRealPath();
        if ($realPath === false) {
            return null;
        }

        $rawContents = @file_get_contents($realPath);
        if ($rawContents === false || $rawContents === '') {
            return null;
        }

        $source = @imagecreatefromstring($rawContents);
        if (! $source instanceof GdImage) {
            return null;
        }

        $source = $this->fixExifOrientation($source, $realPath);
        $origWidth = imagesx($source);
        $origHeight = imagesy($source);
        $wasResized = false;

        if ($origWidth > self::MAX_DIMENSION || $origHeight > self::MAX_DIMENSION) {
            $scale = min(self::MAX_DIMENSION / $origWidth, self::MAX_DIMENSION / $origHeight);
            $newWidth = max(1, (int) round($origWidth * $scale));
            $newHeight = max(1, (int) round($origHeight * $scale));

            $resized = imagecreatetruecolor($newWidth, $newHeight);
            if ($resized instanceof GdImage) {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                if ($transparent !== false) {
                    imagefilledrectangle($resized, 0, 0, $newWidth, $newHeight, $transparent);
                }
                imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);
                imagedestroy($source);
                $source = $resized;
                $wasResized = true;
            }
        }

        imagepalettetotruecolor($source);
        imagealphablending($source, true);
        imagesavealpha($source, true);

        ob_start();
        if (function_exists('imagewebp')) {
            $encoded = imagewebp($source, null, self::WEBP_QUALITY);
            $extension = 'webp';
            $mimeType = 'image/webp';
        } else {
            $encoded = imagejpeg($source, null, self::JPEG_QUALITY);
            $extension = 'jpg';
            $mimeType = 'image/jpeg';
        }
        $compressedContents = ob_get_clean();
        imagedestroy($source);

        if (! $encoded || ! is_string($compressedContents) || $compressedContents === '') {
            return null;
        }

        // Si no fue necesario redimensionar y el original ya es más liviano, conservar el original
        if (! $wasResized && strlen($compressedContents) >= strlen($rawContents)) {
            return null;
        }

        return [
            'contents' => $compressedContents,
            'extension' => $extension,
            'mime_type' => $mimeType,
        ];
    }

    private function fixExifOrientation(GdImage $image, string $realPath): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($realPath);
        if (! is_array($exif) || ! isset($exif['Orientation'])) {
            return $image;
        }

        $rotated = match ((int) $exif['Orientation']) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => false,
        };

        if ($rotated instanceof GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }
}
