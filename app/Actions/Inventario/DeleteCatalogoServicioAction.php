<?php

namespace App\Actions\Inventario;

use App\Models\CatalogoServicio;
use DomainException;
use Illuminate\Support\Facades\DB;

class DeleteCatalogoServicioAction
{
    /**
     * @throws DomainException
     */
    public function execute(CatalogoServicio $servicio): void
    {
        DB::transaction(function () use ($servicio): void {
            if ($servicio->ordenItems()->exists()) {
                throw new DomainException('No se puede eliminar el servicio porque ya fue registrado en órdenes de trabajo.');
            }

            $servicio->delete();
        });
    }
}
