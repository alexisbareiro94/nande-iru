<?php

namespace App\Actions\Inventario;

use App\Models\CatalogoServicio;
use Illuminate\Support\Facades\DB;

class UpdateCatalogoServicioAction
{
    /**
     * @param array{
     *     nombre: string,
     *     categoria_id?: int|null,
     *     codigo?: string|null,
     *     descripcion?: string|null,
     *     precio_base: float|int,
     *     costo_operativo_estimado?: float|int,
     *     tasa_iva?: int,
     *     duracion_estimada_min?: int|null,
     *     activo?: bool
     * } $data
     */
    public function execute(CatalogoServicio $servicio, array $data): CatalogoServicio
    {
        return DB::transaction(function () use ($servicio, $data): CatalogoServicio {
            $servicio->update([
                'categoria_id' => $data['categoria_id'] ?? null,
                'codigo' => ! empty($data['codigo']) ? trim($data['codigo']) : null,
                'nombre' => trim($data['nombre']),
                'descripcion' => ! empty($data['descripcion']) ? trim($data['descripcion']) : null,
                'precio_base' => (float) $data['precio_base'],
                'costo_operativo_estimado' => isset($data['costo_operativo_estimado']) ? (float) $data['costo_operativo_estimado'] : 0.0,
                'tasa_iva' => $data['tasa_iva'] ?? 10,
                'duracion_estimada_min' => $data['duracion_estimada_min'] ?? null,
                'activo' => $data['activo'] ?? true,
            ]);

            return $servicio->fresh() ?? $servicio;
        });
    }
}
