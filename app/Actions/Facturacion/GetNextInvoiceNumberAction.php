<?php

namespace App\Actions\Facturacion;

use App\Models\Factura;
use App\Models\Timbrado;

class GetNextInvoiceNumberAction
{
    /**
     * Calcula y sugiere el próximo número de factura preimpresa correlativo para el tenant,
     * priorizando talonarios autorizados por la DNIT con sus respectivas alertas de vencimiento y agotamiento.
     *
     * @return array{
     *     timbrado_id: ?int,
     *     timbrado: string,
     *     establecimiento: string,
     *     punto_expedicion: string,
     *     numero_factura: string,
     *     nro_completo: string,
     *     rango_inicial: int,
     *     rango_final: int,
     *     vigencia_hasta: ?string,
     *     is_vigente: bool,
     *     is_vencido: bool,
     *     is_agotado: bool,
     *     alerta_vencimiento: bool,
     *     alerta_agotamiento: bool,
     *     dias_para_vencer: ?int,
     *     porcentaje_utilizado: float,
     *     numeros_restantes: int
     * }
     */
    public function execute(
        int $tenantId,
        ?string $timbrado = null,
        ?string $establecimiento = null,
        ?string $puntoExpedicion = null
    ): array {
        /** @var Timbrado|null $timbradoRecord */
        $timbradoRecord = Timbrado::where('tenant_id', $tenantId)
            ->where('activo', true)
            ->when($timbrado !== null, fn ($q) => $q->where('numero_timbrado', trim((string) $timbrado)))
            ->when($establecimiento !== null, fn ($q) => $q->where('establecimiento', str_pad(trim((string) $establecimiento), 3, '0', STR_PAD_LEFT)))
            ->when($puntoExpedicion !== null, fn ($q) => $q->where('punto_expedicion', str_pad(trim((string) $puntoExpedicion), 3, '0', STR_PAD_LEFT)))
            ->orderByDesc('es_predeterminado')
            ->orderByDesc('id')
            ->first();

        if ($timbradoRecord !== null) {
            $timbrado = $timbradoRecord->numero_timbrado;
            $establecimiento = $timbradoRecord->establecimiento;
            $puntoExpedicion = $timbradoRecord->punto_expedicion;

            $maxNumero = Factura::where('tenant_id', $tenantId)
                ->where('timbrado', $timbrado)
                ->where('establecimiento', $establecimiento)
                ->where('punto_expedicion', $puntoExpedicion)
                ->max('numero_factura');

            $nextSeq = $maxNumero !== null
                ? (((int) $maxNumero) + 1)
                : max($timbradoRecord->numero_actual + 1, $timbradoRecord->rango_inicial);

            $numeroFactura = str_pad((string) $nextSeq, 7, '0', STR_PAD_LEFT);
            $isAgotado = $nextSeq > $timbradoRecord->rango_final;

            return [
                'timbrado_id' => $timbradoRecord->id,
                'timbrado' => $timbrado,
                'establecimiento' => $establecimiento,
                'punto_expedicion' => $puntoExpedicion,
                'numero_factura' => $numeroFactura,
                'nro_completo' => "{$establecimiento}-{$puntoExpedicion}-{$numeroFactura}",
                'rango_inicial' => $timbradoRecord->rango_inicial,
                'rango_final' => $timbradoRecord->rango_final,
                'vigencia_hasta' => $timbradoRecord->vigencia_hasta->toDateString(),
                'is_vigente' => $timbradoRecord->isVigente() && ! $isAgotado,
                'is_vencido' => $timbradoRecord->isVencido(),
                'is_agotado' => $isAgotado,
                'alerta_vencimiento' => $timbradoRecord->isProximoAVencer(),
                'alerta_agotamiento' => $timbradoRecord->isProximoAgotarse() || $isAgotado,
                'dias_para_vencer' => $timbradoRecord->diasParaVencer(),
                'porcentaje_utilizado' => $timbradoRecord->porcentajeUtilizado(),
                'numeros_restantes' => max(0, $timbradoRecord->rango_final - ($nextSeq - 1)),
            ];
        }

        // Fallback histórico para tenants sin configuración explícita de timbrado
        /** @var Factura|null $latest */
        $latest = Factura::where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->first();

        $timbrado = trim((string) ($timbrado ?: ($latest?->timbrado ?: '12345678')));
        $establecimiento = str_pad(trim((string) ($establecimiento ?: ($latest?->establecimiento ?: '001'))), 3, '0', STR_PAD_LEFT);
        $puntoExpedicion = str_pad(trim((string) ($puntoExpedicion ?: ($latest?->punto_expedicion ?: '001'))), 3, '0', STR_PAD_LEFT);

        $maxNumero = Factura::where('tenant_id', $tenantId)
            ->where('timbrado', $timbrado)
            ->where('establecimiento', $establecimiento)
            ->where('punto_expedicion', $puntoExpedicion)
            ->max('numero_factura');

        $nextSeq = $maxNumero !== null ? (((int) $maxNumero) + 1) : 1;
        $numeroFactura = str_pad((string) $nextSeq, 7, '0', STR_PAD_LEFT);

        return [
            'timbrado_id' => null,
            'timbrado' => $timbrado,
            'establecimiento' => $establecimiento,
            'punto_expedicion' => $puntoExpedicion,
            'numero_factura' => $numeroFactura,
            'nro_completo' => "{$establecimiento}-{$puntoExpedicion}-{$numeroFactura}",
            'rango_inicial' => 1,
            'rango_final' => 9999999,
            'vigencia_hasta' => null,
            'is_vigente' => true,
            'is_vencido' => false,
            'is_agotado' => false,
            'alerta_vencimiento' => false,
            'alerta_agotamiento' => false,
            'dias_para_vencer' => null,
            'porcentaje_utilizado' => 0.0,
            'numeros_restantes' => 9999999,
        ];
    }
}
