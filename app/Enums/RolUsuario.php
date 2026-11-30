<?php

namespace App\Enums;

enum RolUsuario: string
{
    case Admin = 'admin';
    case Cajero = 'cajero';
    case JefeTaller = 'jefe_taller';
    case Vendedor = 'vendedor';
    case Lectura = 'lectura';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Cajero => 'Cajero',
            self::JefeTaller => 'Jefe de Taller',
            self::Vendedor => 'Vendedor',
            self::Lectura => 'Solo Lectura',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Admin => 'Acceso total y configuración del sistema.',
            self::Cajero => 'Gestión de caja, cobranzas y facturación.',
            self::JefeTaller => 'Supervisión técnica, órdenes de trabajo e inventario.',
            self::Vendedor => 'Atención al cliente y cotizaciones en mostrador.',
            self::Lectura => 'Acceso de consulta sin permisos de modificación.',
        };
    }
}
