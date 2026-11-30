<?php

namespace App\Actions\Clientes;

use App\Enums\TipoCliente;
use App\Models\Cliente;
use Illuminate\Support\Facades\DB;

class UpdateClienteAction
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
    public function execute(Cliente $cliente, array $data): Cliente
    {
        return DB::transaction(function () use ($cliente, $data): Cliente {
            $updateData = [
                'nombre_razon_social' => trim($data['nombre_razon_social']),
                'ruc_ci' => ! empty($data['ruc_ci']) ? trim($data['ruc_ci']) : null,
                'telefono' => ! empty($data['telefono']) ? trim($data['telefono']) : null,
                'email' => ! empty($data['email']) ? trim($data['email']) : null,
                'direccion' => ! empty($data['direccion']) ? trim($data['direccion']) : null,
                'permite_cuenta_corriente' => $data['permite_cuenta_corriente'] ?? $cliente->permite_cuenta_corriente,
                'limite_credito' => $data['limite_credito'] ?? $cliente->limite_credito,
                'notas' => ! empty($data['notas']) ? trim($data['notas']) : null,
                'activo' => $data['activo'] ?? $cliente->activo,
            ];

            if (array_key_exists('tipo_cliente', $data) && ! empty($data['tipo_cliente'])) {
                $updateData['tipo_cliente'] = $data['tipo_cliente'] instanceof TipoCliente ? $data['tipo_cliente'] : TipoCliente::from($data['tipo_cliente']);
            }

            $cliente->update($updateData);

            return $cliente;
        });
    }
}
