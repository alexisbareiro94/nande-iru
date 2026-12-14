<?php

namespace App\Enums;

enum ModoMargenPrecio: string
{
    case MantenerActual = 'mantener_actual';
    case PorcentajeFijo = 'porcentaje_fijo';

    public function label(): string
    {
        return match ($this) {
            self::MantenerActual => 'Mantener margen actual de cada producto',
            self::PorcentajeFijo => 'Aplicar porcentaje fijo a todos',
        };
    }
}
