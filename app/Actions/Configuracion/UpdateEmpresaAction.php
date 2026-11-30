<?php

namespace App\Actions\Configuracion;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

class UpdateEmpresaAction
{
    /**
     * @param array{
     *     nombre_comercial: string,
     *     razon_social?: ?string,
     *     ruc: string,
     *     telefono?: ?string,
     *     direccion?: ?string,
     *     correo_empresa?: ?string,
     *     sitio_web?: ?string,
     *     ciudad?: ?string,
     *     departamento?: ?string,
     *     leyenda_legal_factura?: ?string,
     *     dias_alerta_vencimiento_timbrado?: ?int,
     *     porcentaje_alerta_agotamiento_timbrado?: ?float
     * } $data
     */
    public function execute(Tenant $tenant, array $data): Tenant
    {
        return DB::transaction(function () use ($tenant, $data): Tenant {
            $currentConfig = $tenant->configuracion ?? [];

            $configKeys = [
                'correo_empresa',
                'sitio_web',
                'ciudad',
                'departamento',
                'leyenda_legal_factura',
                'dias_alerta_vencimiento_timbrado',
                'porcentaje_alerta_agotamiento_timbrado',
            ];

            foreach ($configKeys as $key) {
                if (array_key_exists($key, $data)) {
                    $currentConfig[$key] = $data[$key];
                }
            }

            $tenant->update([
                'nombre_comercial' => trim($data['nombre_comercial']),
                'razon_social' => ! empty($data['razon_social']) ? trim($data['razon_social']) : null,
                'ruc' => trim($data['ruc']),
                'telefono' => ! empty($data['telefono']) ? trim($data['telefono']) : null,
                'direccion' => ! empty($data['direccion']) ? trim($data['direccion']) : null,
                'configuracion' => $currentConfig,
            ]);

            return $tenant->fresh();
        });
    }
}
