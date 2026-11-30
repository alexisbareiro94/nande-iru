<?php

namespace App\Enums;

enum EstadoOperativoOrden: string
{
    case EnProceso = 'en_proceso';
    case FinalizadaTaller = 'finalizada_taller';
    case Completada = 'completada';
    case Anulada = 'anulada';
}
