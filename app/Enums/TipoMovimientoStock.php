<?php

namespace App\Enums;

enum TipoMovimientoStock: string
{
    case Compra = 'compra';
    case Venta = 'venta';
    case EgresoTaller = 'egreso_taller';
    case AnulacionVenta = 'anulacion_venta';
    case AnulacionCompra = 'anulacion_compra';
    case AjustePositivo = 'ajuste_positivo';
    case AjusteNegativo = 'ajuste_negativo';
    case ConsumoInterno = 'consumo_interno';

    public function label(): string
    {
        return match ($this) {
            self::Compra => 'Compra / Entrada',
            self::Venta => 'Venta / Salida por Orden',
            self::EgresoTaller => 'Egreso por Orden de Taller',
            self::AnulacionVenta => 'Anulación de Venta',
            self::AnulacionCompra => 'Anulación de Compra',
            self::AjustePositivo => 'Ajuste de Stock Positivo',
            self::AjusteNegativo => 'Ajuste de Stock Negativo',
            self::ConsumoInterno => 'Consumo Interno de Taller',
        };
    }

    public function esEntrada(): bool
    {
        return match ($this) {
            self::Compra, self::AnulacionVenta, self::AjustePositivo => true,
            self::Venta, self::EgresoTaller, self::AnulacionCompra, self::AjusteNegativo, self::ConsumoInterno => false,
        };
    }
}
