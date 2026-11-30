<?php

namespace App\Actions\Taller;

use App\Enums\TasaIva;
use App\Enums\TipoItem;
use App\Models\CatalogoServicio;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\Producto;
use App\Services\IvaCalculatorService;
use DomainException;
use Illuminate\Support\Facades\DB;

class AddOrdenItemAction
{
    public function __construct(
        protected IvaCalculatorService $ivaCalculator
    ) {}

    /**
     * Agrega un ítem (producto o servicio) a una orden, congelando costos históricos y recalculando IVA.
     *
     * @param array{
     *     tipo_item: string,
     *     producto_id?: ?int,
     *     catalogo_servicio_id?: ?int,
     *     tecnico_ejecutor_id?: ?int,
     *     cantidad: float|int,
     *     precio_unitario_con_iva?: ?float,
     *     descuento_monto?: ?float
     * } $data
     */
    public function execute(int $tenantId, Orden $orden, array $data): OrdenItem
    {
        $tipo = $data['tipo_item'];
        $qty = (float) $data['cantidad'];

        if ($qty <= 0) {
            throw new DomainException('La cantidad del ítem debe ser mayor a 0.');
        }

        if ($tipo === 'producto' && empty($data['producto_id'])) {
            throw new DomainException('Debe seleccionar un producto válido.');
        }

        if ($tipo === 'servicio' && empty($data['catalogo_servicio_id'])) {
            throw new DomainException('Debe seleccionar un servicio válido.');
        }

        return DB::transaction(function () use ($tenantId, $orden, $data, $tipo, $qty): OrdenItem {
            $costoUnitarioHistorico = 0.0;
            $descripcionHistorica = '';
            $tasaIvaVal = 10;
            $precioBase = 0.0;

            if ($tipo === 'producto') {
                /** @var Producto|null $producto */
                $producto = Producto::where('id', $data['producto_id'])
                    ->where('tenant_id', $tenantId)
                    ->first();

                if ($producto === null) {
                    throw new DomainException('El producto seleccionado no existe.');
                }

                $descripcionHistorica = $producto->nombre;
                $costoUnitarioHistorico = (float) $producto->costo_unitario_actual;
                $tasaIvaVal = $producto->tasa_iva instanceof TasaIva ? $producto->tasa_iva->value : (int) $producto->tasa_iva;
                $precioBase = isset($data['precio_unitario_con_iva']) && (float) $data['precio_unitario_con_iva'] > 0
                    ? (float) $data['precio_unitario_con_iva']
                    : (float) $producto->precio_venta_sugerido;
            } else {
                /** @var CatalogoServicio|null $servicio */
                $servicio = CatalogoServicio::where('id', $data['catalogo_servicio_id'])
                    ->where('tenant_id', $tenantId)
                    ->first();

                if ($servicio === null) {
                    throw new DomainException('El servicio seleccionado no existe.');
                }

                $descripcionHistorica = $servicio->nombre;
                $costoUnitarioHistorico = (float) $servicio->costo_operativo_estimado;
                $tasaIvaVal = $servicio->tasa_iva instanceof TasaIva ? $servicio->tasa_iva->value : (int) $servicio->tasa_iva;
                $precioBase = isset($data['precio_unitario_con_iva']) && (float) $data['precio_unitario_con_iva'] > 0
                    ? (float) $data['precio_unitario_con_iva']
                    : (float) $servicio->precio_base;
            }

            $descUnit = (float) ($data['descuento_monto'] ?? 0);

            $breakdown = $this->ivaCalculator->calculateItemBreakdown(
                cantidad: $qty,
                precioUnitarioConIva: $precioBase,
                descuentoMonto: $descUnit,
                costoUnitarioHistorico: $costoUnitarioHistorico,
                tasaIva: $tasaIvaVal
            );

            /** @var OrdenItem $item */
            $item = OrdenItem::create([
                'tenant_id' => $tenantId,
                'orden_id' => $orden->id,
                'tipo_item' => $tipo === 'producto' ? TipoItem::Producto : TipoItem::Servicio,
                'producto_id' => $tipo === 'producto' ? $data['producto_id'] : null,
                'catalogo_servicio_id' => $tipo === 'servicio' ? $data['catalogo_servicio_id'] : null,
                'tecnico_ejecutor_id' => $data['tecnico_ejecutor_id'] ?? null,
                'descripcion_historica' => $descripcionHistorica,
                'cantidad' => $qty,
                'precio_unitario_con_iva' => $breakdown['precio_unitario_con_iva'],
                'descuento_monto' => $breakdown['descuento_monto'],
                'precio_final_unitario' => $breakdown['precio_final_unitario'],
                'costo_unitario_historico' => $breakdown['costo_unitario_historico'],
                'tasa_iva' => $breakdown['tasa_iva'],
                'subtotal_bruto' => $breakdown['subtotal_bruto'],
                'subtotal_iva' => $breakdown['subtotal_iva'],
                'subtotal_neto_sin_iva' => $breakdown['subtotal_neto_sin_iva'],
                'costo_total_historico' => $breakdown['costo_total_historico'],
                'utilidad_bruta_con_iva' => $breakdown['utilidad_bruta_con_iva'],
                'utilidad_bruta_sin_iva' => $breakdown['utilidad_bruta_sin_iva'],
            ]);

            $this->ivaCalculator->recalculateOrderTotals($orden);

            return $item;
        });
    }
}
