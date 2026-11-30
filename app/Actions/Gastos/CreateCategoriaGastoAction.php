<?php

namespace App\Actions\Gastos;

use App\Models\CategoriaGasto;
use DomainException;

class CreateCategoriaGastoAction
{
    /**
     * @param array{
     *     nombre: string,
     *     es_fijo?: bool
     * } $data
     */
    public function execute(int $tenantId, array $data): CategoriaGasto
    {
        $nombre = trim($data['nombre']);
        if ($nombre === '') {
            throw new DomainException('El nombre de la categoría de gasto no puede estar vacío.');
        }

        $existe = CategoriaGasto::where('tenant_id', $tenantId)
            ->whereRaw('LOWER(nombre) = ?', [strtolower($nombre)])
            ->exists();

        if ($existe) {
            throw new DomainException("Ya existe una categoría de gasto con el nombre '{$nombre}'.");
        }

        return CategoriaGasto::create([
            'tenant_id' => $tenantId,
            'nombre' => $nombre,
            'es_fijo' => (bool) ($data['es_fijo'] ?? false),
        ]);
    }
}
