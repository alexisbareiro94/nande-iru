<?php

namespace App\Http\Requests\Catalogos;

use App\Models\Proveedor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProveedorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canMutateOperationalCatalogs() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = (int) $this->user()?->tenant_id;
        $proveedor = $this->route('proveedor');
        $proveedorId = $proveedor instanceof Proveedor ? $proveedor->id : (int) $proveedor;

        return [
            'razon_social' => ['required', 'string', 'max:180'],
            'ruc' => [
                'required',
                'string',
                'max:30',
                Rule::unique('proveedores', 'ruc')
                    ->where('tenant_id', $tenantId)
                    ->ignore($proveedorId),
            ],
            'telefono' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'direccion' => ['nullable', 'string', 'max:500'],
            'dias_credito_habitual' => ['nullable', 'integer', 'min:0', 'max:365'],
            'limite_credito' => ['nullable', 'numeric', 'min:0'],
            'datos_bancarios' => ['nullable', 'array'],
            'datos_bancarios.banco' => ['nullable', 'string', 'max:100'],
            'datos_bancarios.titular' => ['nullable', 'string', 'max:150'],
            'datos_bancarios.numero_cuenta' => ['nullable', 'string', 'max:60'],
            'datos_bancarios.tipo_cuenta' => ['nullable', 'string', 'max:60'],
            'datos_bancarios.alias_cbu' => ['nullable', 'string', 'max:60'],
            'contactos' => ['nullable', 'array'],
            'contactos.*.id' => ['nullable', 'integer'],
            'contactos.*.nombre' => ['required', 'string', 'max:120'],
            'contactos.*.telefono' => ['nullable', 'string', 'max:30'],
            'contactos.*.email' => ['nullable', 'email', 'max:150'],
            'contactos.*.cargo' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'razon_social.required' => 'La razón social del proveedor es obligatoria.',
            'ruc.required' => 'El RUC del proveedor es obligatorio.',
            'ruc.unique' => 'Ya existe un proveedor registrado con este RUC en su empresa.',
            'email.email' => 'El correo electrónico ingresado no tiene un formato válido.',
            'contactos.*.nombre.required' => 'El nombre del contacto es obligatorio.',
        ];
    }
}
