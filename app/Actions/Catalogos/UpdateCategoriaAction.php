<?php

namespace App\Actions\Catalogos;

use App\Enums\TipoCategoria;
use App\Models\Categoria;
use Illuminate\Support\Facades\DB;

class UpdateCategoriaAction
{
    /**
     * @param array{
     *     nombre: string,
     *     tipo: string|TipoCategoria
     * } $data
     */
    public function execute(Categoria $categoria, array $data): Categoria
    {
        return DB::transaction(function () use ($categoria, $data): Categoria {
            $tipo = $data['tipo'] instanceof TipoCategoria
                ? $data['tipo']->value
                : $data['tipo'];

            $categoria->update([
                'nombre' => trim($data['nombre']),
                'tipo' => $tipo,
            ]);

            return $categoria->fresh() ?? $categoria;
        });
    }
}
