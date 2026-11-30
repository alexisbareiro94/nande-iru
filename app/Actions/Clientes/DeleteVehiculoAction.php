<?php

namespace App\Actions\Clientes;

use App\Models\Vehiculo;
use DomainException;
use Illuminate\Support\Facades\DB;

class DeleteVehiculoAction
{
    /**
     * @throws DomainException
     */
    public function execute(Vehiculo $vehiculo): void
    {
        DB::transaction(function () use ($vehiculo): void {
            if ($vehiculo->ordenesTrabajo()->exists() || $vehiculo->ordenes()->exists()) {
                throw new DomainException('No se puede eliminar el vehículo porque registra historial de órdenes de trabajo en el taller.');
            }

            $vehiculo->delete();
        });
    }
}
