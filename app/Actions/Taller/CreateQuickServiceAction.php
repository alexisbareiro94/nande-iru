<?php

namespace App\Actions\Taller;

use App\Actions\Caja\AccumulateCustomerChargeAction;
use App\Actions\Caja\ProcessCashRegisterPaymentAction;
use App\Actions\Inventario\RecordStockMovementAction;
use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\OrigenOrden;
use App\Enums\TipoItem;
use App\Enums\TipoMovimientoStock;
use App\Models\Cliente;
use App\Models\Orden;
use App\Models\OrdenTrabajo;
use App\Models\Vehiculo;
use App\Services\IvaCalculatorService;
use DomainException;
use Illuminate\Support\Facades\DB;

class CreateQuickServiceAction
{
    public function __construct(
        protected AddOrdenItemAction $addOrdenItemAction,
        protected RecordStockMovementAction $recordStockMovementAction,
        protected ProcessCashRegisterPaymentAction $processPaymentAction,
        protected AccumulateCustomerChargeAction $accumulateCustomerChargeAction,
        protected IvaCalculatorService $ivaCalculator
    ) {}

    /**
     * Registra un servicio rápido al paso o venta de mostrador y opcionalmente ejecuta el cobro inmediato en caja.
     *
     * @param array{
     *     cliente_id?: ?int,
     *     vehiculo_id?: ?int,
     *     tecnico_principal_id?: ?int,
     *     observaciones?: ?string,
     *     items: list<array{
     *         tipo_item: string,
     *         producto_id?: ?int,
     *         catalogo_servicio_id?: ?int,
     *         tecnico_ejecutor_id?: ?int,
     *         cantidad: float|int,
     *         precio_unitario_con_iva?: ?float,
     *         descuento_monto?: ?float
     *     }>,
     *     sesion_caja_id?: ?int,
     *     metodos_pago?: list<array{
     *         metodo_pago: string,
     *         monto: float|int,
     *         referencia_comprobante?: ?string
     *     }>
     * } $data
     */
    public function execute(int $tenantId, int $userId, array $data): Orden
    {
        if (empty($data['items'])) {
            throw new DomainException('Debe incluir al menos un producto o servicio para registrar la operación.');
        }

        return DB::transaction(function () use ($tenantId, $userId, $data): Orden {
            // 1. Resolver el cliente (o asignar/crear consumidor final del tenant)
            $cliente = null;
            if (! empty($data['cliente_id'])) {
                $cliente = Cliente::where('id', $data['cliente_id'])
                    ->where('tenant_id', $tenantId)
                    ->first();
            }

            if ($cliente === null) {
                $cliente = Cliente::firstOrCreate(
                    [
                        'tenant_id' => $tenantId,
                        'ruc_ci' => '44444401-7',
                    ],
                    [
                        'nombre_razon_social' => 'Consumidor Final / Cliente Ocasional',
                        'permite_cuenta_corriente' => false,
                        'limite_credito' => 0,
                    ]
                );
            }

            // 2. Resolver vehículo opcional
            $vehiculoId = null;
            if (! empty($data['vehiculo_id'])) {
                $vehiculo = Vehiculo::where('id', $data['vehiculo_id'])
                    ->where('tenant_id', $tenantId)
                    ->first();
                $vehiculoId = $vehiculo?->id;
            }

            // 3. Generar número correlativo unificado de Orden de Trabajo: OT-YYYYMM-XXXX
            $prefix = 'OT-'.now()->format('Ym').'-';
            $latest = Orden::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('numero_orden', 'like', "{$prefix}%")
                ->orderByDesc('id')
                ->value('numero_orden');

            $seq = 1;
            if ($latest && preg_match('/-(\d+)$/', $latest, $matches)) {
                $seq = ((int) $matches[1]) + 1;
            }
            $numeroOrden = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

            // 4. Crear la orden como Orden de Trabajo ejecutada (finalizada en taller)
            /** @var Orden $orden */
            $orden = Orden::create([
                'tenant_id' => $tenantId,
                'numero_orden' => $numeroOrden,
                'cliente_id' => $cliente->id,
                'vehiculo_id' => $vehiculoId,
                'vendedor_id' => null,
                'origen' => OrigenOrden::Taller,
                'fecha_emision' => now(),
                'estado_operativo' => EstadoOperativoOrden::FinalizadaTaller,
                'estado_pago' => EstadoPagoOrden::Pendiente,
                'estado_facturacion' => EstadoFacturacion::NoFacturado,
                'observaciones' => isset($data['observaciones']) ? trim((string) $data['observaciones']) : null,
                'created_by' => $userId,
            ]);

            $tecnicoPrincipalId = ! empty($data['tecnico_principal_id']) ? (int) $data['tecnico_principal_id'] : null;
            $esConsumidorFinal = $cliente->ruc_ci === '44444401-7';
            $requiereCompletarFicha = $vehiculoId === null || $tecnicoPrincipalId === null || $esConsumidorFinal;

            OrdenTrabajo::create([
                'tenant_id' => $tenantId,
                'orden_id' => $orden->id,
                'vehiculo_id' => $vehiculoId,
                'tecnico_principal_id' => $tecnicoPrincipalId,
                'requiere_completar_ficha' => $requiereCompletarFicha,
                'fecha_ingreso' => now(),
                'fecha_finalizacion' => now(),
            ]);

            // 5. Imputar ítems congelando costos y calculando IVA
            $itemsData = $data['items'];
            $hasIndividualDiscounts = collect($itemsData)->contains(fn ($it) => ! empty($it['descuento_monto']) && (float) $it['descuento_monto'] > 0);

            if (! $hasIndividualDiscounts && (! empty($data['descuento_total']) || ! empty($data['porcentaje_descuento']))) {
                $subtotalBrutoOriginal = 0.0;
                foreach ($itemsData as $it) {
                    $cant = (float) ($it['cantidad'] ?? 1);
                    $p = (float) ($it['precio_unitario_con_iva'] ?? 0);
                    $subtotalBrutoOriginal += round($cant * $p, 2);
                }

                $descuentoTotalDeseado = 0.0;
                if (! empty($data['porcentaje_descuento'])) {
                    $pct = min(100.0, max(0.0, (float) $data['porcentaje_descuento']));
                    $descuentoTotalDeseado = round($subtotalBrutoOriginal * ($pct / 100.0), 2);
                } else {
                    $descuentoTotalDeseado = min($subtotalBrutoOriginal, round(max(0.0, (float) $data['descuento_total']), 2));
                }

                $descAcumulado = 0.0;
                $totalCount = count($itemsData);
                foreach ($itemsData as $idx => &$itRef) {
                    $cant = (float) ($itRef['cantidad'] ?? 1);
                    $p = (float) ($itRef['precio_unitario_con_iva'] ?? 0);
                    $itemBruto = round($cant * $p, 2);

                    if ($idx === $totalCount - 1) {
                        $itemDescTotal = max(0.0, round($descuentoTotalDeseado - $descAcumulado, 2));
                    } else {
                        $peso = $subtotalBrutoOriginal > 0 ? ($itemBruto / $subtotalBrutoOriginal) : 0;
                        $itemDescTotal = min($itemBruto, round($descuentoTotalDeseado * $peso, 2));
                        $descAcumulado += $itemDescTotal;
                    }

                    $descUnit = $cant > 0 ? round($itemDescTotal / $cant, 2) : 0.0;
                    $itRef['descuento_monto'] = min($p, $descUnit);
                }
                unset($itRef);
            }

            foreach ($itemsData as $itemData) {
                $item = $this->addOrdenItemAction->execute($tenantId, $orden, $itemData);

                // Si es producto con control de stock, registrar salida inmediata en kardex
                if ($item->tipo_item === TipoItem::Producto && $item->producto_id) {
                    $this->recordStockMovementAction->execute($tenantId, $userId, [
                        'producto_id' => $item->producto_id,
                        'tipo' => TipoMovimientoStock::Venta,
                        'cantidad' => (float) $item->cantidad,
                        'origen_type' => 'orden',
                        'origen_id' => $orden->id,
                        'motivo' => "Salida por Venta / Servicio Rápido en Caja #{$orden->numero_orden}",
                    ]);
                }
            }

            $this->ivaCalculator->recalculateOrderTotals($orden);
            $orden->refresh();

            // 6. Si se solicita cobrar o acumular inmediatamente
            $tipoFacturacion = $data['tipo_facturacion'] ?? 'no_facturar';

            if ($tipoFacturacion === 'acumular') {
                $this->accumulateCustomerChargeAction->execute($tenantId, $userId, $orden);
                $orden->refresh();
            } elseif (! empty($data['sesion_caja_id']) && ! empty($data['metodos_pago'])) {
                $this->processPaymentAction->execute($tenantId, $userId, [
                    'sesion_caja_id' => (int) $data['sesion_caja_id'],
                    'cliente_id' => $cliente->id,
                    'orden_ids' => [$orden->id],
                    'metodos_pago' => $data['metodos_pago'],
                    'tipo_facturacion' => $tipoFacturacion,
                    'factura_timbrado' => $data['factura_timbrado'] ?? null,
                    'factura_establecimiento' => $data['factura_establecimiento'] ?? null,
                    'factura_punto_expedicion' => $data['factura_punto_expedicion'] ?? null,
                    'factura_numero' => $data['factura_numero'] ?? null,
                    'factura_razon_social' => $data['factura_razon_social'] ?? null,
                    'factura_ruc_ci' => $data['factura_ruc_ci'] ?? null,
                    'observaciones' => "Cobro inmediato al paso - {$orden->numero_orden}",
                ]);

                $orden->refresh();
            }

            return $orden->load(['ordenTrabajo', 'items.producto', 'items.servicio', 'cliente', 'vehiculo']);
        });
    }
}
