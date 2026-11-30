<?php

namespace App\Enums;

enum TipoMarca: string
{
    case Producto = 'producto';
    case Vehiculo = 'vehiculo';

    public function label(): string
    {
        return match ($this) {
            self::Producto => 'Cubiertas y Productos',
            self::Vehiculo => 'Vehículos',
        };
    }
}
