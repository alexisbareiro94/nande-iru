<?php

namespace App\Actions\Catalogos;

use App\Enums\TipoMarca;
use App\Models\Marca;
use Illuminate\Support\Facades\DB;

class CreateMarcaAction
{
    /**
     * @param array{
     *     nombre: string,
     *     tipo?: string|TipoMarca|null
     * } $data
     */
    public function execute(int $tenantId, array $data): Marca
    {
        return DB::transaction(function () use ($tenantId, $data): Marca {
            $tipo = TipoMarca::Producto;
            if (! empty($data['tipo'])) {
                $tipo = $data['tipo'] instanceof TipoMarca ? $data['tipo'] : TipoMarca::from($data['tipo']);
            }

            return Marca::create([
                'tenant_id' => $tenantId,
                'nombre' => trim($data['nombre']),
                'tipo' => $tipo,
            ]);
        });
    }
}
