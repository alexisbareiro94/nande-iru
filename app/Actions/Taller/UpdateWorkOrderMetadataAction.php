<?php

namespace App\Actions\Taller;

use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoPagoOrden;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\Orden;
use App\Models\OrdenItem;
use App\Models\OrdenTrabajo;
use App\Models\Vehiculo;
use DomainException;
use Illuminate\Support\Facades\DB;

class UpdateWorkOrderMetadataAction
{
    /**
     * Actualiza la ficha operativa (vehículo, cliente, técnico, diagnóstico y observaciones) de una OT sin alterar montos ni stock.
     *
     * @param array{
     *     cliente_id?: ?int,
     *     vehiculo_id?: ?int,
     *     tecnico_principal_id?: ?int,
     *     kilometraje_ingreso?: ?int,
     *     diagnostico_ingreso?: ?string,
     *     trabajo_realizado?: ?string,
     *     observaciones?: ?string,
     *     proximo_servicio_km?: ?int,
     *     proximo_servicio_fecha?: ?string,
     *     valores_alineacion?: ?array<string, mixed>,
     *     item_tecnicos?: list<array{id: int, tecnico_ejecutor_id?: ?int}>,
     *     marcar_ficha_completa?: ?bool
     * } $data
     */
    public function execute(int $tenantId, Orden $orden, array $data): Orden
    {
        if ($orden->tenant_id !== $tenantId) {
            throw new DomainException('La orden no pertenece a la empresa actual.');
        }

        if ($orden->estado_operativo === EstadoOperativoOrden::Anulada) {
            throw new DomainException('No se puede editar la ficha de una orden anulada.');
        }

        return DB::transaction(function () use ($tenantId, $orden, $data): Orden {
            // 1. Validar y actualizar cliente si fue modificado
            if (array_key_exists('cliente_id', $data)) {
                $newClienteId = ! empty($data['cliente_id']) ? (int) $data['cliente_id'] : null;

                if ($newClienteId !== $orden->cliente_id) {
                    $tieneFacturaEmitida = $orden->estado_facturacion !== EstadoFacturacion::NoFacturado
                        || $orden->facturas()->where('estado', '!=', 'anulada')->exists();

                    if ($tieneFacturaEmitida) {
                        throw new DomainException('No se puede cambiar el cliente de una orden que ya fue facturada o acumulada para facturación.');
                    }

                    if ($orden->estado_pago === EstadoPagoOrden::AcumuladoCuenta) {
                        throw new DomainException('No se puede cambiar el cliente de una orden acumulada en cuenta corriente.');
                    }

                    if ($newClienteId !== null) {
                        /** @var Cliente|null $nuevoCliente */
                        $nuevoCliente = Cliente::where('id', $newClienteId)
                            ->where('tenant_id', $tenantId)
                            ->first();

                        if ($nuevoCliente === null) {
                            throw new DomainException('El cliente seleccionado no existe.');
                        }
                    }

                    // Si existía un cobro de Consumidor Final exclusivo para esta orden, actualizar también su cliente
                    if ($newClienteId !== null) {
                        $imputaciones = $orden->imputaciones()->with('cobro.cliente')->get();
                        foreach ($imputaciones as $imp) {
                            /** @var Cobro|null $cobro */
                            $cobro = $imp->cobro;
                            if (
                                $cobro !== null
                                && $cobro->cliente?->ruc_ci === '44444401-7'
                                && $cobro->imputaciones()->count() === 1
                            ) {
                                $cobro->update(['cliente_id' => $newClienteId]);
                            }
                        }
                    }

                    $orden->cliente_id = $newClienteId;
                }
            }

            // 2. Validar y actualizar vehículo si fue modificado
            /** @var Vehiculo|null $vehiculo */
            $vehiculo = $orden->vehiculo;
            if (array_key_exists('vehiculo_id', $data)) {
                $newVehiculoId = ! empty($data['vehiculo_id']) ? (int) $data['vehiculo_id'] : null;
                if ($newVehiculoId !== null) {
                    $vehiculo = Vehiculo::where('id', $newVehiculoId)
                        ->where('tenant_id', $tenantId)
                        ->first();
                    if ($vehiculo === null) {
                        throw new DomainException('El vehículo seleccionado no existe.');
                    }
                    $orden->vehiculo_id = $vehiculo->id;
                } else {
                    $vehiculo = null;
                    $orden->vehiculo_id = null;
                }
            }

            if (array_key_exists('observaciones', $data)) {
                $orden->observaciones = $data['observaciones'] !== null ? trim((string) $data['observaciones']) : null;
            }

            $orden->save();

            // 3. Actualizar o crear la ficha OrdenTrabajo
            /** @var OrdenTrabajo $ot */
            $ot = $orden->ordenTrabajo ?: OrdenTrabajo::create([
                'tenant_id' => $tenantId,
                'orden_id' => $orden->id,
                'vehiculo_id' => $orden->vehiculo_id,
                'fecha_ingreso' => $orden->fecha_emision ?? now(),
                'fecha_finalizacion' => $orden->estado_operativo === EstadoOperativoOrden::EnProceso ? null : now(),
            ]);

            $ot->vehiculo_id = $orden->vehiculo_id;

            if (array_key_exists('tecnico_principal_id', $data)) {
                $ot->tecnico_principal_id = ! empty($data['tecnico_principal_id']) ? (int) $data['tecnico_principal_id'] : null;
            }

            if (array_key_exists('kilometraje_ingreso', $data)) {
                $ot->kilometraje_ingreso = $data['kilometraje_ingreso'] !== null ? (int) $data['kilometraje_ingreso'] : null;
            } elseif ($ot->kilometraje_ingreso === null && $vehiculo !== null) {
                $ot->kilometraje_ingreso = $vehiculo->kilometraje_actual;
            }

            if (array_key_exists('diagnostico_ingreso', $data)) {
                $ot->diagnostico_ingreso = $data['diagnostico_ingreso'] !== null ? trim((string) $data['diagnostico_ingreso']) : null;
            }

            if (array_key_exists('trabajo_realizado', $data)) {
                $ot->trabajo_realizado = $data['trabajo_realizado'] !== null ? trim((string) $data['trabajo_realizado']) : null;
            }

            if (array_key_exists('proximo_servicio_km', $data)) {
                $ot->proximo_servicio_km = $data['proximo_servicio_km'] !== null ? (int) $data['proximo_servicio_km'] : null;
            }

            if (array_key_exists('proximo_servicio_fecha', $data)) {
                $ot->proximo_servicio_fecha = $data['proximo_servicio_fecha'];
            }

            if (array_key_exists('valores_alineacion', $data)) {
                $ot->valores_alineacion = $data['valores_alineacion'];
            }

            // Actualizar kilometraje actual del vehículo si el de ingreso es superior
            if ($vehiculo !== null && $ot->kilometraje_ingreso !== null && $ot->kilometraje_ingreso > (int) $vehiculo->kilometraje_actual) {
                $vehiculo->kilometraje_actual = $ot->kilometraje_ingreso;
                $vehiculo->save();
            }

            // 4. Actualizar técnico ejecutor de los ítems de servicio si se enviaron
            if (! empty($data['item_tecnicos'])) {
                foreach ($data['item_tecnicos'] as $itemTec) {
                    $tecnicoId = ! empty($itemTec['tecnico_ejecutor_id']) ? (int) $itemTec['tecnico_ejecutor_id'] : null;
                    OrdenItem::where('tenant_id', $tenantId)
                        ->where('orden_id', $orden->id)
                        ->where('id', (int) $itemTec['id'])
                        ->update(['tecnico_ejecutor_id' => $tecnicoId]);
                }
            }

            // 5. Resolver estado de notificación (requiere_completar_ficha)
            if (array_key_exists('marcar_ficha_completa', $data) && $data['marcar_ficha_completa'] !== null) {
                $ot->requiere_completar_ficha = ! (bool) $data['marcar_ficha_completa'];
            } elseif ($ot->vehiculo_id !== null && $ot->tecnico_principal_id !== null) {
                $ot->requiere_completar_ficha = false;
            }

            $ot->save();

            return $orden->fresh(['ordenTrabajo.tecnicoPrincipal', 'cliente', 'vehiculo.marca', 'vehiculo.mecanico', 'items.tecnicoEjecutor']) ?? $orden;
        });
    }
}
