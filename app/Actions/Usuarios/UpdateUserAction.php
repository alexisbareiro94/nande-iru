<?php

namespace App\Actions\Usuarios;

use App\Enums\RolUsuario;
use App\Models\Empleado;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UpdateUserAction
{
    /**
     * @param array{
     *     name: string,
     *     username?: ?string,
     *     email: string,
     *     password?: ?string,
     *     rol: string|RolUsuario,
     *     activo?: bool,
     *     empleado_id?: ?int
     * } $data
     */
    public function execute(User $user, array $data, ?User $currentUser = null): User
    {
        if ($currentUser && $currentUser->id === $user->id) {
            if (isset($data['activo']) && ! $data['activo']) {
                throw new DomainException('No puedes desactivar tu propia cuenta de usuario.');
            }

            $targetRole = $data['rol'] instanceof RolUsuario ? $data['rol'] : RolUsuario::from($data['rol']);
            if ($targetRole !== RolUsuario::Admin) {
                throw new DomainException('No puedes revocar tu propio rol de administrador.');
            }
        }

        return DB::transaction(function () use ($user, $data): User {
            $updateData = [
                'name' => trim($data['name']),
                'email' => strtolower(trim($data['email'])),
                'rol' => $data['rol'] instanceof RolUsuario ? $data['rol'] : RolUsuario::from($data['rol']),
            ];

            if (array_key_exists('username', $data)) {
                $updateData['username'] = ! empty($data['username']) ? strtolower(trim($data['username'])) : null;
            }

            if (array_key_exists('activo', $data)) {
                $updateData['activo'] = (bool) $data['activo'];
            }

            if (! empty($data['password'])) {
                $updateData['password'] = Hash::make($data['password']);
            }

            $user->update($updateData);

            if (array_key_exists('empleado_id', $data)) {
                $newEmpleadoId = $data['empleado_id'];

                Empleado::where('tenant_id', $user->tenant_id)
                    ->where('user_id', $user->id)
                    ->when($newEmpleadoId !== null, fn ($q) => $q->where('id', '!=', $newEmpleadoId))
                    ->update(['user_id' => null]);

                if ($newEmpleadoId !== null) {
                    Empleado::where('tenant_id', $user->tenant_id)
                        ->where('id', $newEmpleadoId)
                        ->update(['user_id' => $user->id]);
                }
            }

            return $user->fresh('empleado');
        });
    }
}
