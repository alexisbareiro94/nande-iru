<?php

namespace App\Enums;

enum EstadoPresupuesto: string
{
    case Borrador = 'borrador';
    case Emitido = 'emitido';
    case Aprobado = 'aprobado';
    case Rechazado = 'rechazado';
    case Convertido = 'convertido';
    case Vencido = 'vencido';

    public function label(): string
    {
        return match ($this) {
            self::Borrador => 'Borrador',
            self::Emitido => 'Emitido',
            self::Aprobado => 'Aprobado',
            self::Rechazado => 'Rechazado',
            self::Convertido => 'Convertido a Taller',
            self::Vencido => 'Vencido',
        };
    }
}
