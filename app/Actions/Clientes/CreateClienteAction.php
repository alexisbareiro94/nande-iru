<?php

namespace App\Actions\Clientes;

use App\Enums\TipoCliente;
use App\Models\Cliente;
use Illuminate\Support\Facades\DB;

class CreateClienteAction
{
    /**
     * @param array{
     *     nombre_razon_social: string,
     *     tipo_cliente?: string|TipoCliente|null,
     *     ruc_ci?: ?string,
     *     telefono?: ?string,
     *     email?: ?string,
     *     direccion?: ?string,
     *     permite_cuenta_corriente?: bool,
     *     limite_credito?: float|int|string,
     *     notas?: ?string,
     *     activo?: bool
     * } $data
     */
    public function execute(int $tenantId, array $data): Cliente
    {
        return DB::transaction(function () use ($tenantId, $data): Cliente {
            $tipoCliente = TipoCliente::Particular;
            if (! empty($data['tipo_cliente'])) {
                $tipoCliente = $data['tipo_cliente'] instanceof TipoCliente ? $data['tipo_cliente'] : TipoCliente::from($data['tipo_cliente']);
            }

            return Cliente::create([
                'tenant_id' => $tenantId,
                'nombre_razon_social' => trim($data['nombre_razon_social']),
                'tipo_cliente' => $tipoCliente,
                'ruc_ci' => ! empty($data['ruc_ci']) ? trim($data['ruc_ci']) : null,
                'telefono' => ! empty($data['telefono']) ? trim($data['telefono']) : null,
                'email' => ! empty($data['email']) ? trim($data['email']) : null,
                'direccion' => ! empty($data['direccion']) ? trim($data['direccion']) : null,
                'permite_cuenta_corriente' => $data['permite_cuenta_corriente'] ?? true,
                'limite_credito' => $data['limite_credito'] ?? 0,
                'saldo_pendiente_cache' => 0,
                'notas' => ! empty($data['notas']) ? trim($data['notas']) : null,
                'activo' => $data['activo'] ?? true,
            ]);
        });
    }
}
