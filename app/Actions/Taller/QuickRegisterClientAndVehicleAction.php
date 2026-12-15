<?php

namespace App\Actions\Taller;

use App\Enums\TipoCliente;
use App\Models\Cliente;
use App\Models\Vehiculo;
use Illuminate\Support\Facades\DB;

class QuickRegisterClientAndVehicleAction
{
    /**
     * @param array{
     *     cliente_id?: ?int,
     *     mecanico_id?: ?int,
     *     mecanico_nombre?: ?string,
     *     mecanico_telefono?: ?string,
     *     nombre_razon_social?: ?string,
     *     ruc_ci?: ?string,
     *     telefono?: ?string,
     *     patente: string,
     *     modelo: string,
     *     marca_id?: ?int,
     *     anio?: ?int,
     *     color?: ?string,
     *     kilometraje_actual?: ?int,
     *     medida_cubierta_habitual?: ?string,
     *     observaciones?: ?string
     * } $data
     * @return array{cliente: ?Cliente, vehiculo: Vehiculo}
     */
    public function execute(int $tenantId, array $data): array
    {
        return DB::transaction(function () use ($tenantId, $data): array {
            // 1. Resolver o registrar Cliente (opcional)
            $cliente = null;

            if (! empty($data['cliente_id'])) {
                /** @var Cliente $cliente */
                $cliente = Cliente::where('tenant_id', $tenantId)->findOrFail((int) $data['cliente_id']);
            } elseif (! empty($data['nombre_razon_social'])) {
                $rucCi = ! empty($data['ruc_ci']) ? trim((string) $data['ruc_ci']) : null;

                if ($rucCi !== null) {
                    $cliente = Cliente::where('tenant_id', $tenantId)->where('ruc_ci', $rucCi)->first();
                }

                if (! $cliente) {
                    $cliente = Cliente::create([
                        'tenant_id' => $tenantId,
                        'nombre_razon_social' => trim((string) $data['nombre_razon_social']),
                        'tipo_cliente' => TipoCliente::Particular,
                        'ruc_ci' => $rucCi,
                        'telefono' => ! empty($data['telefono']) ? trim((string) $data['telefono']) : null,
                        'permite_cuenta_corriente' => true,
                        'limite_credito' => 0,
                        'saldo_pendiente_cache' => 0,
                        'activo' => true,
                    ]);
                }
            }

            if ($cliente !== null && ! empty($data['telefono']) && empty($cliente->telefono)) {
                $cliente->update(['telefono' => trim((string) $data['telefono'])]);
            }

            // 2. Registrar Vehículo (vinculado al cliente si fue informado)
            $patente = Vehiculo::normalizarPatente((string) $data['patente']);

            $vehiculo = Vehiculo::create([
                'tenant_id' => $tenantId,
                'cliente_id' => $cliente?->id,
                'mecanico_id' => ! empty($data['mecanico_id']) ? (int) $data['mecanico_id'] : null,
                'mecanico_nombre' => ! empty($data['mecanico_nombre']) ? trim((string) $data['mecanico_nombre']) : null,
                'mecanico_telefono' => ! empty($data['mecanico_telefono']) ? trim((string) $data['mecanico_telefono']) : null,
                'marca_id' => ! empty($data['marca_id']) ? (int) $data['marca_id'] : null,
                'patente' => $patente,
                'modelo' => trim((string) $data['modelo']),
                'anio' => ! empty($data['anio']) ? (int) $data['anio'] : null,
                'color' => ! empty($data['color']) ? trim((string) $data['color']) : null,
                'medida_cubierta_habitual' => ! empty($data['medida_cubierta_habitual']) ? trim((string) $data['medida_cubierta_habitual']) : null,
                'kilometraje_actual' => isset($data['kilometraje_actual']) && $data['kilometraje_actual'] !== '' ? (int) $data['kilometraje_actual'] : null,
                'observaciones' => ! empty($data['observaciones']) ? trim((string) $data['observaciones']) : null,
            ]);

            $vehiculo->load(['marca:id,nombre', 'cliente:id,nombre_razon_social', 'mecanico:id,nombre_razon_social']);

            return [
                'cliente' => $cliente,
                'vehiculo' => $vehiculo,
            ];
        });
    }
}
