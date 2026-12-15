<?php

namespace App\Actions\Taller;

use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Enums\OrigenOrden;
use App\Models\Cliente;
use App\Models\Orden;
use App\Models\OrdenTrabajo;
use App\Models\Vehiculo;
use App\Services\IvaCalculatorService;
use DomainException;
use Illuminate\Support\Facades\DB;

class CreateWorkOrderAction
{
    public function __construct(
        protected AddOrdenItemAction $addOrdenItemAction,
        protected IvaCalculatorService $ivaCalculator
    ) {}

    /**
     * Crea una orden de taller con su ficha técnica de trabajo y carga opcional de ítems iniciales.
     *
     * @param array{
     *     cliente_id?: ?int,
     *     vehiculo_id?: ?int,
     *     tecnico_principal_id?: ?int,
     *     vendedor_id?: ?int,
     *     kilometraje_ingreso?: ?int,
     *     diagnostico_ingreso?: ?string,
     *     observaciones?: ?string,
     *     checklist_recepcion?: ?array<string, mixed>,
     *     items?: list<array{
     *         tipo_item: string,
     *         producto_id?: ?int,
     *         catalogo_servicio_id?: ?int,
     *         tecnico_ejecutor_id?: ?int,
     *         cantidad: float|int,
     *         precio_unitario_con_iva?: ?float,
     *         descuento_monto?: ?float
     *     }>
     * } $data
     */
    public function execute(int $tenantId, int $userId, array $data): Orden
    {
        return DB::transaction(function () use ($tenantId, $userId, $data): Orden {
            /** @var Vehiculo|null $vehiculo */
            $vehiculo = null;
            if (! empty($data['vehiculo_id'])) {
                $vehiculo = Vehiculo::where('id', $data['vehiculo_id'])
                    ->where('tenant_id', $tenantId)
                    ->first();

                if ($vehiculo === null) {
                    throw new DomainException('El vehículo seleccionado no existe.');
                }
            }

            $clienteId = ! empty($data['cliente_id']) ? (int) $data['cliente_id'] : $vehiculo?->cliente_id;

            /** @var Cliente|null $cliente */
            $cliente = $clienteId !== null
                ? Cliente::where('id', $clienteId)->where('tenant_id', $tenantId)->first()
                : null;

            // Kilometraje de ingreso (opcional)
            $kilometrajeIngreso = isset($data['kilometraje_ingreso']) && $data['kilometraje_ingreso'] !== '' && $data['kilometraje_ingreso'] !== null
                ? (int) $data['kilometraje_ingreso']
                : $vehiculo?->kilometraje_actual;

            // Generar número correlativo por tenant: OT-YYYYMM-XXXX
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

            /** @var Orden $orden */
            $orden = Orden::create([
                'tenant_id' => $tenantId,
                'numero_orden' => $numeroOrden,
                'cliente_id' => $cliente->id ?? null,
                'vehiculo_id' => $vehiculo?->id,
                'vendedor_id' => $data['vendedor_id'] ?? null,
                'origen' => OrigenOrden::Taller,
                'fecha_emision' => now(),
                'estado_operativo' => EstadoOperativoOrden::EnProceso,
                'estado_pago' => EstadoPagoOrden::Pendiente,
                'estado_facturacion' => EstadoFacturacion::NoFacturado,
                'observaciones' => isset($data['observaciones']) ? trim((string) $data['observaciones']) : null,
                'created_by' => $userId,
            ]);

            OrdenTrabajo::create([
                'tenant_id' => $tenantId,
                'orden_id' => $orden->id,
                'vehiculo_id' => $vehiculo?->id,
                'tecnico_principal_id' => $data['tecnico_principal_id'] ?? null,
                'kilometraje_ingreso' => $kilometrajeIngreso,
                'diagnostico_ingreso' => isset($data['diagnostico_ingreso']) ? trim((string) $data['diagnostico_ingreso']) : null,
                'checklist_recepcion' => $data['checklist_recepcion'] ?? null,
                'requiere_completar_ficha' => $vehiculo === null,
                'fecha_ingreso' => now(),
            ]);

            // Actualizar kilometraje actual del vehículo si el de ingreso es superior
            if ($vehiculo !== null && $kilometrajeIngreso !== null && $kilometrajeIngreso > (int) $vehiculo->kilometraje_actual) {
                $vehiculo->kilometraje_actual = $kilometrajeIngreso;
                $vehiculo->save();
            }

            if (! empty($data['items'])) {
                foreach ($data['items'] as $itemData) {
                    $this->addOrdenItemAction->execute($tenantId, $orden, $itemData);
                }
            } else {
                $this->ivaCalculator->recalculateOrderTotals($orden);
            }

            $orden->refresh();

            return $orden->load(['ordenTrabajo', 'items', 'cliente', 'vehiculo']);
        });
    }
}
