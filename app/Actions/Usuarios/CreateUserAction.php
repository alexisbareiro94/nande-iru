<?php

namespace App\Actions\Usuarios;

use App\Enums\RolUsuario;
use App\Models\Empleado;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CreateUserAction
{
    /**
     * @param array{
     *     name: string,
     *     username?: ?string,
     *     email: string,
     *     password: string,
     *     rol: string|RolUsuario,
     *     activo?: bool,
     *     empleado_id?: ?int
     * } $data
     */
    public function execute(int $tenantId, array $data): User
    {
        return DB::transaction(function () use ($tenantId, $data): User {
            $user = User::create([
                'tenant_id' => $tenantId,
                'name' => trim($data['name']),
                'username' => ! empty($data['username']) ? strtolower(trim($data['username'])) : null,
                'email' => strtolower(trim($data['email'])),
                'password' => Hash::make($data['password']),
                'rol' => $data['rol'] instanceof RolUsuario ? $data['rol'] : RolUsuario::from($data['rol']),
                'activo' => $data['activo'] ?? true,
            ]);

            if (! empty($data['empleado_id'])) {
                Empleado::where('tenant_id', $tenantId)
                    ->where('id', $data['empleado_id'])
                    ->update(['user_id' => $user->id]);
            }

            return $user->load('empleado');
        });
    }
}
