<?php

namespace App\Actions\Catalogos;

use App\Models\Proveedor;
use DomainException;
use Illuminate\Support\Facades\DB;

class DeleteProveedorAction
{
    /**
     * @throws DomainException
     */
    public function execute(Proveedor $proveedor): void
    {
        DB::transaction(function () use ($proveedor): void {
            if ($proveedor->compras()->exists()) {
                throw new DomainException('No se puede eliminar el proveedor porque registra compras asociadas.');
            }

            if ($proveedor->productos()->exists()) {
                throw new DomainException('No se puede eliminar el proveedor porque es proveedor habitual de productos.');
            }

            $proveedor->contactos()->delete();
            $proveedor->delete();
        });
    }
}
