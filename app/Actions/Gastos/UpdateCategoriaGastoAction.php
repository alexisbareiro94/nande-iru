<?php

namespace App\Actions\Gastos;

use App\Models\CategoriaGasto;
use DomainException;

class UpdateCategoriaGastoAction
{
    /**
     * @param array{
     *     nombre?: string,
     *     es_fijo?: bool
     * } $data
     */
    public function execute(int $tenantId, CategoriaGasto $categoria, array $data): CategoriaGasto
    {
        if (isset($data['nombre'])) {
            $nombre = trim($data['nombre']);
            if ($nombre === '') {
                throw new DomainException('El nombre de la categoría de gasto no puede estar vacío.');
            }

            $existe = CategoriaGasto::where('tenant_id', $tenantId)
                ->where('id', '!=', $categoria->id)
                ->whereRaw('LOWER(nombre) = ?', [strtolower($nombre)])
                ->exists();

            if ($existe) {
                throw new DomainException("Ya existe otra categoría de gasto con el nombre '{$nombre}'.");
            }

            $categoria->nombre = $nombre;
        }

        if (array_key_exists('es_fijo', $data)) {
            $categoria->es_fijo = (bool) $data['es_fijo'];
        }

        $categoria->save();

        return $categoria;
    }
}
