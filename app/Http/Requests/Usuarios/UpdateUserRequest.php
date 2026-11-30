<?php

namespace App\Http\Requests\Usuarios;

use App\Enums\RolUsuario;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->isAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = (int) $this->user()?->tenant_id;
        /** @var User|string|int $targetUser */
        $targetUser = $this->route('usuario') ?? $this->route('user');
        $userId = $targetUser instanceof User ? $targetUser->id : (int) $targetUser;

        return [
            'name' => ['required', 'string', 'max:120'],
            'username' => [
                'nullable',
                'string',
                'max:60',
                'regex:/^[a-zA-Z0-9._-]+$/',
                Rule::unique('users', 'username')
                    ->where('tenant_id', $tenantId)
                    ->ignore($userId),
            ],
            'email' => [
                'required',
                'string',
                'email',
                'max:150',
                Rule::unique('users', 'email')
                    ->where('tenant_id', $tenantId)
                    ->ignore($userId),
            ],
            'password' => ['nullable', 'string', Password::min(8)],
            'rol' => ['required', new Enum(RolUsuario::class)],
            'activo' => ['boolean'],
            'empleado_id' => [
                'nullable',
                'integer',
                Rule::exists('empleados', 'id')->where('tenant_id', $tenantId),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre del usuario es obligatorio.',
            'name.max' => 'El nombre no puede superar los 120 caracteres.',
            'username.regex' => 'El nombre de usuario solo puede contener letras, números, puntos, guiones y guiones bajos.',
            'username.unique' => 'Ya existe otro usuario con este nombre de usuario en la empresa.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'Debe ingresar un correo electrónico válido.',
            'email.unique' => 'Ya existe otro usuario registrado con este correo en la empresa.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres si desea actualizarla.',
            'rol.required' => 'Debe asignar un rol de acceso al usuario.',
            'empleado_id.exists' => 'El empleado seleccionado no es válido para este taller.',
        ];
    }
}
