<?php

namespace App\Enums;

enum EtapaFotoOrden: string
{
    case Ingreso = 'ingreso';
    case Proceso = 'proceso';
    case Egreso = 'egreso';

    public function label(): string
    {
        return match ($this) {
            self::Ingreso => 'Ingreso / Recepción',
            self::Proceso => 'Proceso / Alineación / Trabajo',
            self::Egreso => 'Egreso / Entrega Final',
        };
    }
}
