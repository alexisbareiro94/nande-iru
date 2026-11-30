<?php

namespace App\Actions\Empleados;

use App\Models\Empleado;
use DomainException;
use Illuminate\Support\Facades\DB;

class DeleteEmpleadoAction
{
    /**
     * @throws DomainException
     */
    public function execute(Empleado $empleado): void
    {
        DB::transaction(function () use ($empleado): void {
            if ($empleado->ordenesTrabajo()->exists() || $empleado->serviciosEjecutados()->exists()) {
                throw new DomainException('No se puede eliminar el empleado porque tiene órdenes de trabajo o servicios técnicos asignados en pista.');
            }

            if ($empleado->liquidaciones()->exists()) {
                throw new DomainException('No se puede eliminar el empleado porque registra liquidaciones salariales en el historial financiero.');
            }

            if ($empleado->ordenesComoVendedor()->exists()) {
                throw new DomainException('No se puede eliminar el empleado porque figura como vendedor de operaciones comerciales.');
            }

            $empleado->delete();
        });
    }
}
