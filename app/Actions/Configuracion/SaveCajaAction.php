<?php

namespace App\Actions\Configuracion;

use App\Models\Caja;
use Illuminate\Support\Facades\DB;

class SaveCajaAction
{
    /**
     * @param array{
     *     nombre: string,
     *     codigo?: ?string,
     *     punto_expedicion_defecto?: string,
     *     descripcion?: ?string,
     *     activa?: bool
     * } $data
     */
    public function execute(int $tenantId, array $data, ?Caja $caja = null): Caja
    {
        return DB::transaction(function () use ($tenantId, $data, $caja): Caja {
            $puntoExpedicion = str_pad(trim((string) ($data['punto_expedicion_defecto'] ?? '001')), 3, '0', STR_PAD_LEFT);

            $payload = [
                'tenant_id' => $tenantId,
                'nombre' => trim($data['nombre']),
                'codigo' => ! empty($data['codigo']) ? strtoupper(trim($data['codigo'])) : null,
                'punto_expedicion_defecto' => $puntoExpedicion,
                'descripcion' => ! empty($data['descripcion']) ? trim($data['descripcion']) : null,
                'activa' => array_key_exists('activa', $data) ? (bool) $data['activa'] : ($caja?->activa ?? true),
            ];

            if ($caja !== null) {
                $caja->update($payload);

                return $caja->fresh();
            }

            return Caja::create($payload);
        });
    }
}
