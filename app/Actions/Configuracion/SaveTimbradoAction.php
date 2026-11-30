<?php

namespace App\Actions\Configuracion;

use App\Models\Timbrado;
use Illuminate\Support\Facades\DB;

class SaveTimbradoAction
{
    /**
     * @param array{
     *     numero_timbrado: string,
     *     establecimiento: string,
     *     punto_expedicion: string,
     *     tipo_documento?: string,
     *     vigencia_desde: string,
     *     vigencia_hasta: string,
     *     rango_inicial: int,
     *     rango_final: int,
     *     numero_actual?: ?int,
     *     activo?: bool,
     *     es_predeterminado?: bool,
     *     observaciones?: ?string
     * } $data
     */
    public function execute(int $tenantId, array $data, ?Timbrado $timbrado = null): Timbrado
    {
        return DB::transaction(function () use ($tenantId, $data, $timbrado): Timbrado {
            $establecimiento = str_pad(trim((string) $data['establecimiento']), 3, '0', STR_PAD_LEFT);
            $puntoExpedicion = str_pad(trim((string) $data['punto_expedicion']), 3, '0', STR_PAD_LEFT);
            $tipoDocumento = $data['tipo_documento'] ?? 'factura';
            $esPredeterminado = $data['es_predeterminado'] ?? true;
            $activo = $data['activo'] ?? true;

            if ($esPredeterminado) {
                // Desmarcar otros timbrados predeterminados del mismo punto y tipo de documento
                Timbrado::where('tenant_id', $tenantId)
                    ->where('establecimiento', $establecimiento)
                    ->where('punto_expedicion', $puntoExpedicion)
                    ->where('tipo_documento', $tipoDocumento)
                    ->when($timbrado !== null, fn ($q) => $q->where('id', '!=', $timbrado->id))
                    ->update(['es_predeterminado' => false]);
            }

            $payload = [
                'tenant_id' => $tenantId,
                'numero_timbrado' => trim($data['numero_timbrado']),
                'establecimiento' => $establecimiento,
                'punto_expedicion' => $puntoExpedicion,
                'tipo_documento' => $tipoDocumento,
                'vigencia_desde' => $data['vigencia_desde'],
                'vigencia_hasta' => $data['vigencia_hasta'],
                'rango_inicial' => (int) $data['rango_inicial'],
                'rango_final' => (int) $data['rango_final'],
                'numero_actual' => array_key_exists('numero_actual', $data) && $data['numero_actual'] !== null
                    ? (int) $data['numero_actual']
                    : ($timbrado?->numero_actual ?? max(0, (int) $data['rango_inicial'] - 1)),
                'activo' => (bool) $activo,
                'es_predeterminado' => (bool) $esPredeterminado,
                'observaciones' => ! empty($data['observaciones']) ? trim($data['observaciones']) : null,
            ];

            if ($timbrado !== null) {
                $timbrado->update($payload);

                return $timbrado->fresh();
            }

            return Timbrado::create($payload);
        });
    }
}
