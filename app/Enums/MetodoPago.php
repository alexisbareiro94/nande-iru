<?php

namespace App\Enums;

enum MetodoPago: string
{
    case Efectivo = 'efectivo';
    case Transferencia = 'transferencia';
    case PosDebito = 'pos_debito';
    case PosCredito = 'pos_credito';
    case Qr = 'qr';
    case Cheque = 'cheque';
    case Mixto = 'mixto';

    public function label(): string
    {
        return match ($this) {
            self::Efectivo => 'Efectivo',
            self::Transferencia => 'Transferencia Bancaria',
            self::PosDebito => 'POS Débito',
            self::PosCredito => 'POS Crédito',
            self::Qr => 'Cobro / Pago QR',
            self::Cheque => 'Cheque',
            self::Mixto => 'Mixto',
        };
    }
}
