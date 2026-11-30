<?php

namespace App\Enums;

enum TipoLiquidacionSalario: string
{
    case SueldoMensual = 'sueldo_mensual';
    case Adelanto = 'adelanto';
    case Comision = 'comision';
    case Aguinaldo = 'aguinaldo';
    case Bono = 'bono';

    public function label(): string
    {
        return match ($this) {
            self::SueldoMensual => 'Sueldo Mensual',
            self::Adelanto => 'Adelanto Quincenal',
            self::Comision => 'Comisión por Servicios',
            self::Aguinaldo => 'Aguinaldo',
            self::Bono => 'Bono / Gratificación',
        };
    }
}
