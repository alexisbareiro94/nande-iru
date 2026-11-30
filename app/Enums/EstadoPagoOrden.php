<?php

namespace App\Enums;

enum EstadoPagoOrden: string
{
    case Pendiente = 'pendiente';
    case AcumuladoCuenta = 'acumulado_cuenta';
    case Parcial = 'parcial';
    case Pagado = 'pagado';
    case Anulado = 'anulado';
}
