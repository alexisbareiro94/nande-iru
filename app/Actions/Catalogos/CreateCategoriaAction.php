<?php

namespace App\Actions\Catalogos;

use App\Enums\TipoCategoria;
use App\Models\Categoria;
use Illuminate\Support\Facades\DB;

class CreateCategoriaAction
{
    /**
     * @param array{
     *     nombre: string,
     *     tipo: string|TipoCategoria
     * } $data
     */
    public function execute(int $tenantId, array $data): Categoria
    {
        return DB::transaction(function () use ($tenantId, $data): Categoria {
            $tipo = $data['tipo'] instanceof TipoCategoria
                ? $data['tipo']->value
                : $data['tipo'];

            return Categoria::create([
                'tenant_id' => $tenantId,
                'nombre' => trim($data['nombre']),
                'tipo' => $tipo,
            ]);
        });
    }
}
