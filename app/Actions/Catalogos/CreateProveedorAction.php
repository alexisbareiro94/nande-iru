<?php

namespace App\Actions\Catalogos;

use App\Models\Proveedor;
use Illuminate\Support\Facades\DB;

class CreateProveedorAction
{
    /**
     * @param array{
     *     razon_social: string,
     *     ruc: string,
     *     telefono?: ?string,
     *     email?: ?string,
     *     direccion?: ?string,
     *     datos_bancarios?: ?array<string, mixed>,
     *     contactos?: list<array{
     *         nombre: string,
     *         telefono?: ?string,
     *         email?: ?string,
     *         cargo?: ?string
     *     }>
     * } $data
     */
    public function execute(int $tenantId, array $data): Proveedor
    {
        return DB::transaction(function () use ($tenantId, $data): Proveedor {
            $proveedor = Proveedor::create([
                'tenant_id' => $tenantId,
                'razon_social' => trim($data['razon_social']),
                'ruc' => trim($data['ruc']),
                'telefono' => isset($data['telefono']) ? trim($data['telefono']) : null,
                'email' => isset($data['email']) ? trim($data['email']) : null,
                'direccion' => isset($data['direccion']) ? trim($data['direccion']) : null,
                'dias_credito_habitual' => isset($data['dias_credito_habitual']) ? (int) $data['dias_credito_habitual'] : 30,
                'limite_credito' => isset($data['limite_credito']) ? (float) $data['limite_credito'] : 0,
                'datos_bancarios' => $data['datos_bancarios'] ?? null,
            ]);

            if (! empty($data['contactos'])) {
                foreach ($data['contactos'] as $contacto) {
                    $nombre = trim($contacto['nombre']);
                    if ($nombre !== '') {
                        $proveedor->contactos()->create([
                            'tenant_id' => $tenantId,
                            'nombre' => $nombre,
                            'telefono' => isset($contacto['telefono']) ? trim($contacto['telefono']) : null,
                            'email' => isset($contacto['email']) ? trim($contacto['email']) : null,
                            'cargo' => isset($contacto['cargo']) ? trim($contacto['cargo']) : null,
                        ]);
                    }
                }
            }

            return $proveedor->load('contactos');
        });
    }
}
