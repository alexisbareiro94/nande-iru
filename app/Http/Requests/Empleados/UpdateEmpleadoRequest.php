<?php

namespace App\Http\Requests\Empleados;

use App\Enums\CargoEmpleado;
use App\Enums\ModalidadPagoEmpleado;
use App\Enums\RolUsuario;
use App\Models\Empleado;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;

class UpdateEmpleadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Empleado $empleado */
        $empleado = $this->route('empleado');
        $tenantId = (int) $this->user()?->tenant_id;
        $linkedUserId = $empleado->user_id;

        return [
            'user_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where('tenant_id', $tenantId),
            ],
            'crear_usuario' => ['nullable', 'boolean'],
            'usuario_nombre' => ['nullable', 'string', 'max:120'],
            'usuario_username' => [
                'nullable',
                'string',
                'max:60',
                'regex:/^[a-zA-Z0-9._-]+$/',
                Rule::unique('users', 'username')
                    ->where('tenant_id', $tenantId)
                    ->ignore($linkedUserId),
            ],
            'usuario_email' => [
                'nullable',
                'string',
                'email',
                'max:150',
                Rule::unique('users', 'email')
                    ->where('tenant_id', $tenantId)
                    ->ignore($linkedUserId),
            ],
            'usuario_password' => [
                'nullable',
                Rule::requiredIf(fn () => $this->boolean('crear_usuario') && ! $linkedUserId),
                'string',
                Password::min(8),
            ],
            'usuario_rol' => [
                'nullable',
                new Enum(RolUsuario::class),
            ],
            'nombre_completo' => ['required', 'string', 'max:150'],
            'documento_ci' => [
                'required',
                'string',
                'max:30',
                Rule::unique('empleados', 'documento_ci')
                    ->where('tenant_id', $tenantId)
                    ->ignore($empleado->id),
            ],
            'telefono' => ['nullable', 'string', 'max:30'],
            'cargo' => ['required', new Enum(CargoEmpleado::class)],
            'modalidad_pago' => ['required', new Enum(ModalidadPagoEmpleado::class)],
            'salario_base' => ['required', 'numeric', 'min:0'],
            'porcentaje_comision' => ['required', 'numeric', 'min:0', 'max:100'],
            'fecha_ingreso' => ['nullable', 'date'],
            'activo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'usuario_password.required' => 'La contraseña es obligatoria cuando se habilita el acceso al sistema.',
            'usuario_password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'usuario_username.unique' => 'El nombre de usuario ya está registrado en el taller.',
            'usuario_username.regex' => 'El nombre de usuario solo puede contener letras, números, puntos, guiones y guiones bajos.',
            'usuario_email.unique' => 'El correo electrónico ya está registrado en el taller.',
            'usuario_email.email' => 'Debe ingresar un formato de correo electrónico válido.',
            'nombre_completo.required' => 'El nombre completo del empleado es obligatorio.',
            'documento_ci.required' => 'El documento de identidad (CI) es obligatorio.',
            'documento_ci.unique' => 'Ya existe un empleado registrado con esta cédula o documento.',
            'cargo.required' => 'El cargo o función en el taller es obligatorio.',
            'modalidad_pago.required' => 'La modalidad de pago es obligatoria.',
            'salario_base.required' => 'El salario base es obligatorio.',
            'salario_base.min' => 'El salario base no puede ser negativo.',
            'porcentaje_comision.min' => 'El porcentaje de comisión no puede ser menor a 0.',
            'porcentaje_comision.max' => 'El porcentaje de comisión no puede ser mayor a 100.',
        ];
    }
}
