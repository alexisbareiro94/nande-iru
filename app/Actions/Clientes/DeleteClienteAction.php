<?php

namespace App\Actions\Clientes;

use App\Models\Cliente;
use DomainException;
use Illuminate\Support\Facades\DB;

class DeleteClienteAction
{
    /**
     * @throws DomainException
     */
    public function execute(Cliente $cliente): void
    {
        DB::transaction(function () use ($cliente): void {
            if ((float) $cliente->saldo_pendiente_cache > 0) {
                throw new DomainException('No se puede eliminar el cliente porque posee saldo pendiente de cobro en cuenta corriente.');
            }

            if ($cliente->vehiculos()->exists()) {
                throw new DomainException('No se puede eliminar el cliente porque posee vehículos registrados en su flota. Reasigne o elimine los vehículos primero.');
            }

            if ($cliente->vehiculosAtendidos()->exists()) {
                throw new DomainException('No se puede eliminar el cliente porque está referenciado como taller o mecánico externo de vehículos en el sistema.');
            }

            if ($cliente->ordenes()->exists()) {
                throw new DomainException('No se puede eliminar el cliente porque tiene órdenes comerciales o de taller registradas.');
            }

            $cliente->delete();
        });
    }
}
