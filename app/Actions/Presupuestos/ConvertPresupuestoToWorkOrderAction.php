<?php

namespace App\Actions\Presupuestos;

use App\Actions\Taller\CreateWorkOrderAction;
use App\Enums\EstadoPresupuesto;
use App\Models\Orden;
use App\Models\Presupuesto;
use App\Models\Vehiculo;
use DomainException;
use Illuminate\Support\Facades\DB;

class ConvertPresupuestoToWorkOrderAction
{
    public function __construct(
        protected CreateWorkOrderAction $createWorkOrderAction
    ) {}

    /**
     * @param array{
     *     vehiculo_id?: ?int,
     *     cliente_id?: ?int,
     *     tecnico_principal_id?: ?int,
     *     kilometraje_ingreso?: ?int,
     *     diagnostico_ingreso?: ?string,
     *     observaciones?: ?string,
     *     checklist_recepcion?: ?array<string, mixed>
     * } $data
     */
    public function execute(int $tenantId, int $userId, Presupuesto $presupuesto, array $data = []): Orden
    {
        if ($presupuesto->estado === EstadoPresupuesto::Convertido) {
            throw new DomainException("El presupuesto #{$presupuesto->numero_presupuesto} ya fue convertido a orden de trabajo.");
        }

        return DB::transaction(function () use ($tenantId, $userId, $presupuesto, $data): Orden {
            $vehiculoId = ! empty($data['vehiculo_id']) ? (int) $data['vehiculo_id'] : $presupuesto->vehiculo_id;

            if ($vehiculoId === null) {
                throw new DomainException('Para convertir el presupuesto en una orden de taller, debe seleccionar un vehículo registrado.');
            }

            /** @var Vehiculo|null $vehiculo */
            $vehiculo = Vehiculo::where('id', $vehiculoId)->where('tenant_id', $tenantId)->first();
            if ($vehiculo === null) {
                throw new DomainException('El vehículo seleccionado no existe.');
            }

            $clienteId = ! empty($data['cliente_id'])
                ? (int) $data['cliente_id']
                : ($presupuesto->cliente_id ?: $vehiculo->cliente_id);

            $orderItems = [];
            foreach ($presupuesto->items as $item) {
                $orderItems[] = [
                    'tipo_item' => $item->tipo_item->value,
                    'producto_id' => $item->producto_id,
                    'catalogo_servicio_id' => $item->catalogo_servicio_id,
                    'tecnico_ejecutor_id' => $data['tecnico_principal_id'] ?? null,
                    'cantidad' => (float) $item->cantidad,
                    'precio_unitario_con_iva' => (float) $item->precio_unitario_con_iva,
                    'descuento_monto' => (float) $item->descuento_monto,
                ];
            }

            $diagnostico = ! empty($data['diagnostico_ingreso'])
                ? trim((string) $data['diagnostico_ingreso'])
                : "Trabajos según Presupuesto #{$presupuesto->numero_presupuesto}";

            $observaciones = ! empty($data['observaciones'])
                ? trim((string) $data['observaciones'])
                : ($presupuesto->observaciones ?: "Presupuesto cotizado el {$presupuesto->fecha_emision?->format('d/m/Y')}");

            $orden = $this->createWorkOrderAction->execute($tenantId, $userId, [
                'cliente_id' => $clienteId,
                'vehiculo_id' => $vehiculoId,
                'tecnico_principal_id' => ! empty($data['tecnico_principal_id']) ? (int) $data['tecnico_principal_id'] : null,
                'vendedor_id' => $presupuesto->vendedor_id,
                'kilometraje_ingreso' => isset($data['kilometraje_ingreso']) && $data['kilometraje_ingreso'] !== '' ? (int) $data['kilometraje_ingreso'] : null,
                'diagnostico_ingreso' => $diagnostico,
                'observaciones' => $observaciones,
                'checklist_recepcion' => $data['checklist_recepcion'] ?? null,
                'items' => $orderItems,
            ]);

            $presupuesto->update([
                'estado' => EstadoPresupuesto::Convertido,
                'orden_id' => $orden->id,
                'cliente_id' => $clienteId,
                'vehiculo_id' => $vehiculoId,
                'converted_at' => now(),
                'converted_by' => $userId,
            ]);

            return $orden;
        });
    }
}
