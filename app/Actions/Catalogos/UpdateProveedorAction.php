<?php

namespace App\Actions\Catalogos;

use App\Models\Proveedor;
use App\Models\ProveedorContacto;
use Illuminate\Support\Facades\DB;

class UpdateProveedorAction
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
     *         id?: ?int,
     *         nombre: string,
     *         telefono?: ?string,
     *         email?: ?string,
     *         cargo?: ?string
     *     }>
     * } $data
     */
    public function execute(Proveedor $proveedor, array $data): Proveedor
    {
        return DB::transaction(function () use ($proveedor, $data): Proveedor {
            $proveedor->update([
                'razon_social' => trim($data['razon_social']),
                'ruc' => trim($data['ruc']),
                'telefono' => isset($data['telefono']) ? trim($data['telefono']) : null,
                'email' => isset($data['email']) ? trim($data['email']) : null,
                'direccion' => isset($data['direccion']) ? trim($data['direccion']) : null,
                'dias_credito_habitual' => array_key_exists('dias_credito_habitual', $data) ? (int) $data['dias_credito_habitual'] : $proveedor->dias_credito_habitual,
                'limite_credito' => array_key_exists('limite_credito', $data) ? (float) $data['limite_credito'] : $proveedor->limite_credito,
                'datos_bancarios' => $data['datos_bancarios'] ?? null,
            ]);

            if (array_key_exists('contactos', $data)) {
                $keptIds = [];

                $contactos = $data['contactos'];
                foreach ($contactos as $contacto) {
                    $nombre = trim($contacto['nombre']);
                    if ($nombre === '') {
                        continue;
                    }

                    $contactData = [
                        'tenant_id' => $proveedor->tenant_id,
                        'nombre' => $nombre,
                        'telefono' => isset($contacto['telefono']) ? trim($contacto['telefono']) : null,
                        'email' => isset($contacto['email']) ? trim($contacto['email']) : null,
                        'cargo' => isset($contacto['cargo']) ? trim($contacto['cargo']) : null,
                    ];

                    if (! empty($contacto['id'])) {
                        /** @var ProveedorContacto|null $existing */
                        $existing = $proveedor->contactos()->where('id', $contacto['id'])->first();
                        if ($existing !== null) {
                            $existing->update($contactData);
                            $keptIds[] = (int) $existing->id;

                            continue;
                        }
                    }

                    /** @var ProveedorContacto $created */
                    $created = $proveedor->contactos()->create($contactData);
                    $keptIds[] = (int) $created->id;
                }

                $proveedor->contactos()->whereNotIn('id', $keptIds)->delete();
            }

            return $proveedor->load('contactos');
        });
    }
}
