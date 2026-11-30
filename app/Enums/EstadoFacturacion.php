<?php

namespace App\Enums;

enum EstadoFacturacion: string
{
    case NoFacturado = 'no_facturado';
    case FacturadoParcial = 'facturado_parcial';
    case FacturadoTotal = 'facturado_total';
}
