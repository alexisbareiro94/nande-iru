<?php

namespace App\Actions\Clientes;

use App\Models\Vehiculo;
use Illuminate\Support\Facades\DB;

class CreateVehiculoAction
{
    /**
     * @param array{
     *     cliente_id?: ?int,
     *     mecanico_id?: ?int,
     *     mecanico_nombre?: ?string,
     *     mecanico_telefono?: ?string,
     *     marca_id?: ?int,
     *     patente: string,
     *     modelo: string,
     *     anio?: ?int,
     *     color?: ?string,
     *     medida_cubierta_habitual?: ?string,
     *     kilometraje_actual?: ?int,
     *     observaciones?: ?string
     * } $data
     */
    public function execute(int $tenantId, array $data): Vehiculo
    {
        return DB::transaction(function () use ($tenantId, $data): Vehiculo {
            return Vehiculo::create([
                'tenant_id' => $tenantId,
                'cliente_id' => $data['cliente_id'] ?? null,
                'mecanico_id' => $data['mecanico_id'] ?? null,
                'mecanico_nombre' => ! empty($data['mecanico_nombre']) ? trim($data['mecanico_nombre']) : null,
                'mecanico_telefono' => ! empty($data['mecanico_telefono']) ? trim($data['mecanico_telefono']) : null,
                'marca_id' => $data['marca_id'] ?? null,
                'patente' => Vehiculo::normalizarPatente($data['patente']),
                'modelo' => trim($data['modelo']),
                'anio' => $data['anio'] ?? null,
                'color' => ! empty($data['color']) ? trim($data['color']) : null,
                'medida_cubierta_habitual' => ! empty($data['medida_cubierta_habitual']) ? trim($data['medida_cubierta_habitual']) : null,
                'kilometraje_actual' => $data['kilometraje_actual'] ?? null,
                'observaciones' => ! empty($data['observaciones']) ? trim($data['observaciones']) : null,
            ]);
        });
    }
}
