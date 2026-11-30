<?php

namespace App\Enums;

enum TipoCategoria: string
{
    case Cubierta = 'cubierta';
    case Accesorio = 'accesorio';
    case Servicio = 'servicio';
    case InsumoTaller = 'insumo_taller';

    public function label(): string
    {
        return match ($this) {
            self::Cubierta => 'Cubiertas',
            self::Accesorio => 'Accesorios',
            self::Servicio => 'Servicios de Mano de Obra',
            self::InsumoTaller => 'Insumos de Taller',
        };
    }
}
