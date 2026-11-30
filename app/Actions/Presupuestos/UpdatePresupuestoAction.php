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
use DomainException;
use Illuminate\Support\Facades\DB;

class UpdatePresupuestoAction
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
     *     dias_validez?: ?int,
     *     estado?: ?string,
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
    public function execute(int $tenantId, Presupuesto $presupuesto, array $data): Presupuesto
    {
        if ($presupuesto->estado === EstadoPresupuesto::Convertido) {
            throw new DomainException('No se puede modificar un presupuesto que ya ha sido convertido a orden de trabajo.');
        }

        return DB::transaction(function () use ($tenantId, $presupuesto, $data): Presupuesto {
            $diasValidez = isset($data['dias_validez']) && (int) $data['dias_validez'] > 0
                ? (int) $data['dias_validez']
                : (int) $presupuesto->dias_validez;

            $fechaEmision = $presupuesto->fecha_emision ? Carbon::parse($presupuesto->fecha_emision) : now()->startOfDay();
            $fechaVencimiento = (clone $fechaEmision)->addDays($diasValidez);

            $estado = isset($data['estado']) && $data['estado'] !== ''
                ? EstadoPresupuesto::from($data['estado'])
                : $presupuesto->estado;

            $presupuesto->update([
                'cliente_id' => array_key_exists('cliente_id', $data) ? (! empty($data['cliente_id']) ? (int) $data['cliente_id'] : null) : $presupuesto->cliente_id,
                'nombre_cliente' => array_key_exists('nombre_cliente', $data) ? (isset($data['nombre_cliente']) ? trim((string) $data['nombre_cliente']) : null) : $presupuesto->nombre_cliente,
                'telefono_cliente' => array_key_exists('telefono_cliente', $data) ? (isset($data['telefono_cliente']) ? trim((string) $data['telefono_cliente']) : null) : $presupuesto->telefono_cliente,
                'email_cliente' => array_key_exists('email_cliente', $data) ? (isset($data['email_cliente']) ? trim((string) $data['email_cliente']) : null) : $presupuesto->email_cliente,
                'vehiculo_id' => array_key_exists('vehiculo_id', $data) ? (! empty($data['vehiculo_id']) ? (int) $data['vehiculo_id'] : null) : $presupuesto->vehiculo_id,
                'vehiculo_info' => array_key_exists('vehiculo_info', $data) ? (isset($data['vehiculo_info']) ? trim((string) $data['vehiculo_info']) : null) : $presupuesto->vehiculo_info,
                'vendedor_id' => array_key_exists('vendedor_id', $data) ? (! empty($data['vendedor_id']) ? (int) $data['vendedor_id'] : null) : $presupuesto->vendedor_id,
                'dias_validez' => $diasValidez,
                'fecha_vencimiento' => $fechaVencimiento,
                'estado' => $estado,
                'observaciones' => array_key_exists('observaciones', $data) ? (isset($data['observaciones']) ? trim((string) $data['observaciones']) : null) : $presupuesto->observaciones,
            ]);

            if (isset($data['items'])) {
                $presupuesto->items()->delete();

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
