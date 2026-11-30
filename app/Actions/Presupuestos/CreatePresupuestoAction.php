<?php

namespace App\Actions\Presupuestos;

use App\Enums\EstadoPresupuesto;
use App\Enums\TasaIva;
use App\Enums\TipoItem;
use App\Models\CatalogoServicio;
use App\Models\Presupuesto;
use App\Models\PresupuestoItem;
use App\Models\Producto;
use App\Services\IvaCalculatorService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CreatePresupuestoAction
{
    public function __construct(
        protected IvaCalculatorService $ivaCalculator
    ) {}

    /**
     * @param array{
     *     cliente_id?: ?int,
     *     nombre_cliente?: ?string,
     *     telefono_cliente?: ?string,
     *     email_cliente?: ?string,
     *     vehiculo_id?: ?int,
     *     vehiculo_info?: ?string,
     *     vendedor_id?: ?int,
     *     fecha_emision?: ?string,
     *     dias_validez?: ?int,
     *     observaciones?: ?string,
     *     items?: list<array{
     *         tipo_item: string,
     *         producto_id?: ?int,
     *         catalogo_servicio_id?: ?int,
     *         descripcion?: ?string,
     *         cantidad: float|int,
     *         precio_unitario_con_iva: float|int,
     *         descuento_monto?: float|int,
     *         tasa_iva?: int
     *     }>
     * } $data
     */
    public function execute(int $tenantId, int $userId, array $data): Presupuesto
    {
        return DB::transaction(function () use ($tenantId, $userId, $data): Presupuesto {
            $prefix = 'COT-'.now()->format('Ym').'-';
            $latest = Presupuesto::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('numero_presupuesto', 'like', "{$prefix}%")
                ->orderByDesc('id')
                ->value('numero_presupuesto');

            $seq = 1;
            if ($latest && preg_match('/-(\d+)$/', $latest, $matches)) {
                $seq = ((int) $matches[1]) + 1;
            }
            $numeroPresupuesto = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

            $fechaEmision = ! empty($data['fecha_emision'])
                ? Carbon::parse($data['fecha_emision'])->startOfDay()
                : now()->startOfDay();

            $diasValidez = isset($data['dias_validez']) && (int) $data['dias_validez'] > 0
                ? (int) $data['dias_validez']
                : 15;

            $fechaVencimiento = (clone $fechaEmision)->addDays($diasValidez);

            /** @var Presupuesto $presupuesto */
            $presupuesto = Presupuesto::create([
                'tenant_id' => $tenantId,
                'numero_presupuesto' => $numeroPresupuesto,
                'cliente_id' => ! empty($data['cliente_id']) ? (int) $data['cliente_id'] : null,
                'nombre_cliente' => isset($data['nombre_cliente']) ? trim((string) $data['nombre_cliente']) : null,
                'telefono_cliente' => isset($data['telefono_cliente']) ? trim((string) $data['telefono_cliente']) : null,
                'email_cliente' => isset($data['email_cliente']) ? trim((string) $data['email_cliente']) : null,
                'vehiculo_id' => ! empty($data['vehiculo_id']) ? (int) $data['vehiculo_id'] : null,
                'vehiculo_info' => isset($data['vehiculo_info']) ? trim((string) $data['vehiculo_info']) : null,
                'vendedor_id' => ! empty($data['vendedor_id']) ? (int) $data['vendedor_id'] : null,
                'created_by' => $userId,
                'fecha_emision' => $fechaEmision,
                'dias_validez' => $diasValidez,
                'fecha_vencimiento' => $fechaVencimiento,
                'estado' => EstadoPresupuesto::Emitido,
                'observaciones' => isset($data['observaciones']) ? trim((string) $data['observaciones']) : null,
            ]);

            if (! empty($data['items'])) {
                foreach ($data['items'] as $itemData) {
                    $tipoItem = $itemData['tipo_item'] === 'servicio' ? TipoItem::Servicio : TipoItem::Producto;
                    $cantidad = max(0.01, (float) $itemData['cantidad']);
                    $precioUnitario = (float) $itemData['precio_unitario_con_iva'];
                    $descuento = isset($itemData['descuento_monto']) ? (float) $itemData['descuento_monto'] : 0.0;

                    $descripcion = ! empty($itemData['descripcion']) ? trim((string) $itemData['descripcion']) : '';
                    $tasaIva = isset($itemData['tasa_iva']) ? (int) $itemData['tasa_iva'] : 10;
                    $costoHistorico = 0.0;

                    if ($tipoItem === TipoItem::Producto && ! empty($itemData['producto_id'])) {
                        /** @var Producto|null $prod */
                        $prod = Producto::where('id', $itemData['producto_id'])->where('tenant_id', $tenantId)->first();
                        if ($prod) {
                            if ($descripcion === '') {
                                $descripcion = $prod->nombre.($prod->medida_cubierta ? " ({$prod->medida_cubierta})" : '');
                            }
                            $rawTasa = $prod->tasa_iva ?? 10;
                            $tasaIva = $rawTasa instanceof TasaIva ? $rawTasa->value : (int) $rawTasa;
                            $costoHistorico = (float) $prod->costo_unitario_actual;
                        }
                    } elseif ($tipoItem === TipoItem::Servicio && ! empty($itemData['catalogo_servicio_id'])) {
                        /** @var CatalogoServicio|null $serv */
                        $serv = CatalogoServicio::where('id', $itemData['catalogo_servicio_id'])->where('tenant_id', $tenantId)->first();
                        if ($serv) {
                            if ($descripcion === '') {
                                $descripcion = $serv->nombre;
                            }
                            $rawTasa = $serv->tasa_iva ?? 10;
                            $tasaIva = $rawTasa instanceof TasaIva ? $rawTasa->value : (int) $rawTasa;
                        }
                    }

                    if ($descripcion === '') {
                        $descripcion = $tipoItem === TipoItem::Servicio ? 'Servicio de taller' : 'Producto / Insumo';
                    }

                    $breakdown = $this->ivaCalculator->calculateItemBreakdown(
                        $cantidad,
                        $precioUnitario,
                        $descuento,
                        $costoHistorico,
                        $tasaIva
                    );

                    PresupuestoItem::create([
                        'tenant_id' => $tenantId,
                        'presupuesto_id' => $presupuesto->id,
                        'tipo_item' => $tipoItem,
                        'producto_id' => $tipoItem === TipoItem::Producto ? ($itemData['producto_id'] ?? null) : null,
                        'catalogo_servicio_id' => $tipoItem === TipoItem::Servicio ? ($itemData['catalogo_servicio_id'] ?? null) : null,
                        'descripcion' => $descripcion,
                        'cantidad' => $cantidad,
                        'precio_unitario_con_iva' => $breakdown['precio_unitario_con_iva'],
                        'descuento_monto' => $breakdown['descuento_monto'],
                        'precio_final_unitario' => $breakdown['precio_final_unitario'],
                        'tasa_iva' => TasaIva::from($breakdown['tasa_iva']),
                        'subtotal_bruto' => $breakdown['subtotal_bruto'],
                        'subtotal_iva' => $breakdown['subtotal_iva'],
                        'subtotal_neto_sin_iva' => $breakdown['subtotal_neto_sin_iva'],
                    ]);
                }
            }

            $this->ivaCalculator->recalculatePresupuestoTotals($presupuesto);

            return $presupuesto->fresh(['items.producto', 'items.servicio', 'cliente', 'vehiculo', 'vendedor']);
        });
    }
}
