<?php

namespace App\Actions\Inventario;

use App\Models\Producto;
use DomainException;
use Illuminate\Support\Facades\DB;

class DeleteProductoAction
{
    /**
     * @throws DomainException
     */
    public function execute(Producto $producto): void
    {
        DB::transaction(function () use ($producto): void {
            if ($producto->ordenItems()->exists()) {
                throw new DomainException('No se puede eliminar el producto porque está vinculado a órdenes de trabajo.');
            }

            // If product has purchases or movements, we soft delete it so history remains intact
            $producto->delete();
        });
    }
}
