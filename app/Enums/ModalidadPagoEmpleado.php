<?php

namespace App\Enums;

enum ModalidadPagoEmpleado: string
{
    case Mensual = 'mensual';
    case Jornal = 'jornal';
    case Comision = 'comision';

    public function label(): string
    {
        return match ($this) {
            self::Mensual => 'Sueldo Mensual Fijo',
            self::Jornal => 'Jornal Diario',
            self::Comision => 'Comisión Pura',
        };
    }
}
