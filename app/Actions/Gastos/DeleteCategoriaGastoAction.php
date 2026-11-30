<?php

namespace App\Actions\Gastos;

use App\Models\CategoriaGasto;
use DomainException;

class DeleteCategoriaGastoAction
{
    public function execute(int $tenantId, CategoriaGasto $categoria): void
    {
        if ($categoria->gastos()->exists()) {
            throw new DomainException('No se puede eliminar la categoría porque tiene gastos operativos asociados.');
        }

        $categoria->delete();
    }
}
