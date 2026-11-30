<?php

namespace App\Actions\Catalogos;

use App\Models\Categoria;
use DomainException;
use Illuminate\Support\Facades\DB;

class DeleteCategoriaAction
{
    /**
     * @throws DomainException
     */
    public function execute(Categoria $categoria): void
    {
        DB::transaction(function () use ($categoria): void {
            if ($categoria->productos()->exists()) {
                throw new DomainException('No se puede eliminar la categoría porque tiene productos vinculados.');
            }

            if ($categoria->servicios()->exists()) {
                throw new DomainException('No se puede eliminar la categoría porque tiene servicios vinculados.');
            }

            $categoria->delete();
        });
    }
}
