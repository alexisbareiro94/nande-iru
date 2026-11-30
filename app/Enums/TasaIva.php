<?php

namespace App\Enums;

enum TasaIva: int
{
    case Iva10 = 10;
    case Iva5 = 5;
    case Exenta = 0;

    public function label(): string
    {
        return match ($this) {
            self::Iva10 => 'IVA 10%',
            self::Iva5 => 'IVA 5%',
            self::Exenta => 'Exenta (0%)',
        };
    }

    public function porcentaje(): float
    {
        return match ($this) {
            self::Iva10 => 0.10,
            self::Iva5 => 0.05,
            self::Exenta => 0.0,
        };
    }
}
