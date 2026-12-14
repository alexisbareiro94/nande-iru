<?php

namespace App\Actions\Facturacion;

use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\TasaIva;
use App\Models\Cliente;
use App\Models\CobroImputacion;
use App\Models\Factura;
use App\Models\FacturaItem;
use App\Models\FacturaOrden;
use App\Models\Orden;
use App\Models\Timbrado;
use App\Services\EndOfMonthInvoicingReminderService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ConsolidatePendingInvoiceAction
{
    /**
     * Consolida N órdenes acumuladas impagas en 1 sola Factura preimpresa legal con cálculo y discriminación de IVA.
     *
     * @param array{
     *     cliente_id: int,
     *     timbrado: string,
     *     establecimiento: string,
     *     punto_expedicion: string,
     *     numero_factura: string,
     *     fecha_emision?: ?string,
     *     condicion_venta?: ?string,
     *     orden_ids: list<int>,
     *     razon_social_impresa?: ?string,
     *     ruc_ci_impreso?: ?string
     * } $data
     */
    public function execute(int $tenantId, int $userId, array $data): Factura
    {
        $ordenIds = array_values(array_unique($data['orden_ids'] ?? []));
        if (empty($ordenIds)) {
            throw new DomainException('Debe seleccionar al menos una orden para consolidar en la factura.');
        }

        return DB::transaction(function () use ($tenantId, $userId, $data, $ordenIds): Factura {
            // 1. Bloquear y verificar cliente
            /** @var Cliente|null $cliente */
            $cliente = Cliente::where('tenant_id', $tenantId)
                ->where('id', $data['cliente_id'])
                ->lockForUpdate()
                ->first();

            if ($cliente === null) {
                throw new DomainException('El cliente seleccionado no existe.');
            }

            // 2. Bloquear órdenes en orden ascendente (evita deadlocks en PostgreSQL)
            /** @var Collection<int, Orden> $ordenes */
            $ordenes = Orden::where('tenant_id', $tenantId)
                ->whereIn('id', $ordenIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->with(['items', 'vehiculo'])
                ->get();

            if ($ordenes->count() !== count($ordenIds)) {
                throw new DomainException('Una o más órdenes seleccionadas no existen o pertenecen a otro comercio.');
            }

            // 3. Validar estado de cada orden
            foreach ($ordenes as $orden) {
                $titularFacturacionId = $orden->cliente_facturacion_id ?? $orden->cliente_id;
                if ((int) $titularFacturacionId !== (int) $cliente->id) {
                    throw new DomainException("La orden #{$orden->numero_orden} no pertenece al cliente '{$cliente->nombre_razon_social}'.");
                }

                if ($orden->estado_operativo === EstadoOperativoOrden::Anulada) {
                    throw new DomainException("La orden #{$orden->numero_orden} se encuentra anulada y no puede facturarse.");
                }

                if ($orden->estado_facturacion === EstadoFacturacion::FacturadoTotal) {
                    throw new DomainException("La orden #{$orden->numero_orden} ya ha sido facturada previamente en su totalidad.");
                }
            }

            // 4. Formatear y verificar numeración de factura preimpresa
            $timbrado = trim($data['timbrado']);
            if (empty($timbrado)) {
                throw new DomainException('El número de timbrado es obligatorio.');
            }

            $establecimiento = str_pad(trim((string) $data['establecimiento']), 3, '0', STR_PAD_LEFT);
            $puntoExpedicion = str_pad(trim((string) $data['punto_expedicion']), 3, '0', STR_PAD_LEFT);
            $numeroFactura = str_pad(trim((string) $data['numero_factura']), 7, '0', STR_PAD_LEFT);

            $facturaDuplicada = Factura::where('tenant_id', $tenantId)
                ->where('timbrado', $timbrado)
                ->where('establecimiento', $establecimiento)
                ->where('punto_expedicion', $puntoExpedicion)
                ->where('numero_factura', $numeroFactura)
                ->exists();

            if ($facturaDuplicada) {
                throw new DomainException("El comprobante preimpreso {$establecimiento}-{$puntoExpedicion}-{$numeroFactura} bajo el timbrado {$timbrado} ya ha sido registrado.");
            }

            // Validar existencia y vigencia de Timbrado si se encuentra configurado en el taller
            /** @var Timbrado|null $timbradoRecord */
            $timbradoRecord = Timbrado::where('tenant_id', $tenantId)
                ->where('numero_timbrado', $timbrado)
                ->where('establecimiento', $establecimiento)
                ->where('punto_expedicion', $puntoExpedicion)
                ->first();

            if ($timbradoRecord !== null) {
                if ($timbradoRecord->isVencido()) {
                    throw new DomainException("El timbrado N° {$timbrado} se encuentra vencido desde {$timbradoRecord->vigencia_hasta->format('d/m/Y')}. No es legalmente posible emitir facturas con este timbrado.");
                }

                $emisionDate = Carbon::parse($data['fecha_emision'] ?? now()->toDateString())->startOfDay();
                if ($emisionDate->lt($timbradoRecord->vigencia_desde->startOfDay())) {
                    throw new DomainException("El timbrado N° {$timbrado} aún no se encuentra vigente para la fecha seleccionada ({$timbradoRecord->vigencia_desde->format('d/m/Y')}).");
                }

                $numFacturaInt = (int) $numeroFactura;
                if ($numFacturaInt < $timbradoRecord->rango_inicial || $numFacturaInt > $timbradoRecord->rango_final) {
                    throw new DomainException("El número de comprobante {$numeroFactura} se encuentra fuera del rango autorizado ({$timbradoRecord->rango_inicial} a {$timbradoRecord->rango_final}) para el timbrado {$timbrado}.");
                }
            }

            // 5. Calcular discriminación de IVA y preparar ítems de la factura
            $totalGravado10 = 0.0;
            $totalGravado5 = 0.0;
            $totalExento = 0.0;
            $itemsFacturaData = [];

            foreach ($ordenes as $orden) {
                foreach ($orden->items as $item) {
                    $subtotalItem = round((float) $item->subtotal_bruto, 2);
                    if ($subtotalItem <= 0) {
                        continue;
                    }

                    $tasa = $item->tasa_iva instanceof TasaIva ? $item->tasa_iva->value : (int) $item->tasa_iva;
                    $montoGravado10 = 0.0;
                    $montoGravado5 = 0.0;
                    $montoExento = 0.0;

                    if ($tasa === 10) {
                        $montoGravado10 = $subtotalItem;
                        $totalGravado10 += $subtotalItem;
                    } elseif ($tasa === 5) {
                        $montoGravado5 = $subtotalItem;
                        $totalGravado5 += $subtotalItem;
                    } else {
                        $montoExento = $subtotalItem;
                        $totalExento += $subtotalItem;
                    }

                    $desc = $item->descripcion_historica;
                    if ($orden->numero_orden) {
                        $desc .= " (Ord #{$orden->numero_orden})";
                    }

                    $itemsFacturaData[] = [
                        'orden_item_id' => $item->id,
                        'descripcion' => mb_substr($desc, 0, 200),
                        'cantidad' => $item->cantidad,
                        'precio_unitario' => $item->precio_final_unitario,
                        'tasa_iva' => $tasa,
                        'monto_exento' => $montoExento,
                        'monto_gravado_5' => $montoGravado5,
                        'monto_gravado_10' => $montoGravado10,
                        'subtotal' => $subtotalItem,
                    ];
                }
            }

            if (empty($itemsFacturaData)) {
                throw new DomainException('Las órdenes seleccionadas no poseen ítems liquidables para generar la factura.');
            }

            $totalGravado10 = round($totalGravado10, 2);
            $totalGravado5 = round($totalGravado5, 2);
            $totalExento = round($totalExento, 2);

            $totalIva10 = round($totalGravado10 / 11, 2);
            $totalIva5 = round($totalGravado5 / 21, 2);
            $totalIva = round($totalIva10 + $totalIva5, 2);
            $totalFactura = round($totalGravado10 + $totalGravado5 + $totalExento, 2);

            // 6. Crear la Factura Preimpresa Consolidada
            $razonSocial = ! empty($data['razon_social_impresa'])
                ? trim((string) $data['razon_social_impresa'])
                : $cliente->nombre_razon_social;

            $rucCi = ! empty($data['ruc_ci_impreso'])
                ? trim((string) $data['ruc_ci_impreso'])
                : ($cliente->ruc_ci ?: '44444401-7');

            $condicionVenta = ! empty($data['condicion_venta']) && in_array($data['condicion_venta'], ['contado', 'credito'], true)
                ? $data['condicion_venta']
                : 'credito';

            $fechaEmision = ! empty($data['fecha_emision'])
                ? $data['fecha_emision']
                : now()->toDateString();

            /** @var Factura $factura */
            $factura = Factura::create([
                'tenant_id' => $tenantId,
                'cliente_id' => $cliente->id,
                'timbrado_id' => $timbradoRecord?->id,
                'timbrado' => $timbrado,
                'establecimiento' => $establecimiento,
                'punto_expedicion' => $puntoExpedicion,
                'numero_factura' => $numeroFactura,
                'fecha_emision' => $fechaEmision,
                'condicion_venta' => $condicionVenta,
                'razon_social_impresa' => $razonSocial,
                'ruc_ci_impreso' => $rucCi,
                'total_gravado_10' => $totalGravado10,
                'total_iva_10' => $totalIva10,
                'total_gravado_5' => $totalGravado5,
                'total_iva_5' => $totalIva5,
                'total_exento' => $totalExento,
                'total_iva' => $totalIva,
                'total_factura' => $totalFactura,
                'estado' => 'emitida',
                'created_by' => $userId,
            ]);

            if ($timbradoRecord !== null) {
                $timbradoRecord->update([
                    'numero_actual' => max($timbradoRecord->numero_actual, (int) $numeroFactura),
                ]);
            }

            // 7. Insertar los ítems de la factura
            foreach ($itemsFacturaData as $itemData) {
                $itemData['factura_id'] = $factura->id;
                FacturaItem::create($itemData);
            }

            // 8. Vincular órdenes en factura_ordenes y marcar como facturado_total
            foreach ($ordenes as $orden) {
                FacturaOrden::create([
                    'tenant_id' => $tenantId,
                    'factura_id' => $factura->id,
                    'orden_id' => $orden->id,
                    'monto_facturado' => $orden->total_general,
                    'created_at' => now(),
                ]);

                CobroImputacion::where('tenant_id', $tenantId)
                    ->where('orden_id', $orden->id)
                    ->whereNull('factura_id')
                    ->update(['factura_id' => $factura->id]);

                $orden->estado_facturacion = EstadoFacturacion::FacturadoTotal;
                $orden->save();
            }

            $factura = $factura->load(['cliente', 'items', 'ordenes']);

            app(EndOfMonthInvoicingReminderService::class)->clearCache($tenantId);

            return $factura;

        });
    }
}
