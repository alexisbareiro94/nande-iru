<?php

namespace App\Enums;

enum CargoEmpleado: string
{
    case Alineador = 'alineador';
    case Gomero = 'gomero';
    case Mecanico = 'mecanico';
    case Cajero = 'cajero';
    case Vendedor = 'vendedor';
    case Administrativo = 'administrativo';

    public function label(): string
    {
        return match ($this) {
            self::Alineador => 'Alineador',
            self::Gomero => 'Gomero',
            self::Mecanico => 'Mecánico',
            self::Cajero => 'Cajero',
            self::Vendedor => 'Vendedor',
            self::Administrativo => 'Administrativo',
        };
    }
}
