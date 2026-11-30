<?php

namespace App\Enums;

enum TipoCliente: string
{
    case Particular = 'particular';
    case TallerMecanico = 'taller_mecanico';
    case Flota = 'flota';

    public function label(): string
    {
        return match ($this) {
            self::Particular => 'Cliente Particular',
            self::TallerMecanico => 'Taller / Mecánico',
            self::Flota => 'Flota / Empresa',
        };
    }
}
