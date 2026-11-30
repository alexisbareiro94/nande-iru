<?php

namespace App\Actions\Catalogos;

use App\Models\Marca;
use DomainException;
use Illuminate\Support\Facades\DB;

class DeleteMarcaAction
{
    /**
     * @throws DomainException
     */
    public function execute(Marca $marca): void
    {
        DB::transaction(function () use ($marca): void {
            if ($marca->productos()->exists()) {
                throw new DomainException('No se puede eliminar la marca porque tiene productos vinculados.');
            }

            if ($marca->vehiculos()->exists()) {
                throw new DomainException('No se puede eliminar la marca porque tiene vehículos vinculados.');
            }

            $marca->delete();
        });
    }
}
