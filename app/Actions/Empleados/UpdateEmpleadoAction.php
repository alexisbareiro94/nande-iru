<?php

namespace App\Actions\Empleados;

use App\Enums\CargoEmpleado;
use App\Enums\ModalidadPagoEmpleado;
use App\Enums\RolUsuario;
use App\Models\Empleado;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UpdateEmpleadoAction
{
    /**
     * @param array{
     *     user_id?: ?int,
     *     crear_usuario?: bool,
     *     usuario_nombre?: ?string,
     *     usuario_username?: ?string,
     *     usuario_email?: ?string,
     *     usuario_password?: ?string,
     *     usuario_rol?: string|RolUsuario|null,
     *     nombre_completo: string,
     *     documento_ci: string,
     *     telefono?: ?string,
     *     cargo: string|CargoEmpleado,
     *     modalidad_pago: string|ModalidadPagoEmpleado,
     *     salario_base: float|int|string,
     *     porcentaje_comision: float|int|string,
     *     fecha_ingreso?: ?string,
     *     activo?: bool
     * } $data
     */
    public function execute(Empleado $empleado, array $data): Empleado
    {
        return DB::transaction(function () use ($empleado, $data): Empleado {
            $cargo = $data['cargo'] instanceof CargoEmpleado ? $data['cargo'] : CargoEmpleado::from($data['cargo']);
            $userId = array_key_exists('user_id', $data) ? $data['user_id'] : $empleado->user_id;

            if (! empty($data['crear_usuario']) && ! empty($data['usuario_password']) && ! $userId) {
                $username = ! empty($data['usuario_username']) ? strtolower(trim($data['usuario_username'])) : null;
                $email = ! empty($data['usuario_email'])
                    ? strtolower(trim($data['usuario_email']))
                    : ($username ? "{$username}@nandeiru.local" : Str::slug($data['nombre_completo']).'@nandeiru.local');

                $nombreUsuario = ! empty($data['usuario_nombre']) ? trim($data['usuario_nombre']) : trim($data['nombre_completo']);

                $rol = ! empty($data['usuario_rol'])
                    ? ($data['usuario_rol'] instanceof RolUsuario ? $data['usuario_rol'] : RolUsuario::from($data['usuario_rol']))
                    : $this->resolveDefaultRol($cargo);

                $newUser = User::create([
                    'tenant_id' => $empleado->tenant_id,
                    'name' => $nombreUsuario,
                    'username' => $username,
                    'email' => $email,
                    'password' => Hash::make($data['usuario_password']),
                    'rol' => $rol,
                    'activo' => true,
                ]);

                $userId = $newUser->id;
            } elseif ($userId && (! empty($data['usuario_password']) || ! empty($data['usuario_username']) || ! empty($data['usuario_email']) || ! empty($data['usuario_rol']) || ! empty($data['usuario_nombre']))) {
                /** @var User|null $existingUser */
                $existingUser = User::find($userId);
                if ($existingUser) {
                    $userUpdates = [];
                    if (! empty($data['usuario_nombre'])) {
                        $userUpdates['name'] = trim($data['usuario_nombre']);
                    }
                    if (array_key_exists('usuario_username', $data)) {
                        $userUpdates['username'] = ! empty($data['usuario_username']) ? strtolower(trim($data['usuario_username'])) : null;
                    }
                    if (! empty($data['usuario_email'])) {
                        $userUpdates['email'] = strtolower(trim($data['usuario_email']));
                    }
                    if (! empty($data['usuario_password'])) {
                        $userUpdates['password'] = Hash::make($data['usuario_password']);
                    }
                    if (! empty($data['usuario_rol'])) {
                        $userUpdates['rol'] = $data['usuario_rol'] instanceof RolUsuario ? $data['usuario_rol'] : RolUsuario::from($data['usuario_rol']);
                    }
                    if (! empty($userUpdates)) {
                        $existingUser->update($userUpdates);
                    }
                }
            }

            $empleado->update([
                'user_id' => $userId,
                'nombre_completo' => trim($data['nombre_completo']),
                'documento_ci' => trim($data['documento_ci']),
                'telefono' => ! empty($data['telefono']) ? trim($data['telefono']) : null,
                'cargo' => $cargo,
                'modalidad_pago' => $data['modalidad_pago'] instanceof ModalidadPagoEmpleado ? $data['modalidad_pago'] : ModalidadPagoEmpleado::from($data['modalidad_pago']),
                'salario_base' => $data['salario_base'] ?? $empleado->salario_base,
                'porcentaje_comision' => $data['porcentaje_comision'] ?? $empleado->porcentaje_comision,
                'fecha_ingreso' => $data['fecha_ingreso'] ?? $empleado->fecha_ingreso,
                'activo' => $data['activo'] ?? $empleado->activo,
            ]);

            return $empleado->fresh('user');
        });
    }

    protected function resolveDefaultRol(CargoEmpleado $cargo): RolUsuario
    {
        return match ($cargo) {
            CargoEmpleado::Cajero => RolUsuario::Cajero,
            CargoEmpleado::Vendedor => RolUsuario::Vendedor,
            CargoEmpleado::Administrativo => RolUsuario::Admin,
            CargoEmpleado::Mecanico, CargoEmpleado::Alineador, CargoEmpleado::Gomero => RolUsuario::JefeTaller,
        };
    }
}
