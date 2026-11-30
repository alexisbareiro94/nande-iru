<?php

namespace App\Actions\Catalogos;

use App\Enums\TipoMarca;
use App\Models\Marca;
use Illuminate\Support\Facades\DB;

class UpdateMarcaAction
{
    /**
     * @param array{
     *     nombre: string,
     *     tipo?: string|TipoMarca|null
     * } $data
     */
    public function execute(Marca $marca, array $data): Marca
    {
        return DB::transaction(function () use ($marca, $data): Marca {
            $updateData = [
                'nombre' => trim($data['nombre']),
            ];

            if (array_key_exists('tipo', $data) && ! empty($data['tipo'])) {
                $updateData['tipo'] = $data['tipo'] instanceof TipoMarca ? $data['tipo'] : TipoMarca::from($data['tipo']);
            }

            $marca->update($updateData);

            return $marca->fresh() ?? $marca;
        });
    }
}
