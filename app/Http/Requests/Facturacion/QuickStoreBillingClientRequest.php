<?php

namespace App\Http\Requests\Facturacion;

use App\Enums\TipoCliente;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class QuickStoreBillingClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isAdmin() || $user->isCajero());
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nombre_razon_social' => is_string($this->input('nombre_razon_social'))
                ? trim($this->input('nombre_razon_social'))
                : $this->input('nombre_razon_social'),
            'ruc_ci' => is_string($this->input('ruc_ci'))
                ? trim($this->input('ruc_ci'))
                : $this->input('ruc_ci'),
            'telefono' => is_string($this->input('telefono'))
                ? trim($this->input('telefono'))
                : $this->input('telefono'),
            'direccion' => is_string($this->input('direccion'))
                ? trim($this->input('direccion'))
                : $this->input('direccion'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = (int) $this->user()?->tenant_id;

        return [
            'nombre_razon_social' => ['required', 'string', 'max:180'],
            'tipo_cliente' => ['nullable', new Enum(TipoCliente::class)],
            'ruc_ci' => [
                'required',
                'string',
                'max:30',
                Rule::unique('clientes', 'ruc_ci')->where('tenant_id', $tenantId),
            ],
            'telefono' => ['nullable', 'string', 'max:30'],
            'direccion' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre_razon_social.required' => 'El nombre o razón social del cliente es obligatorio.',
            'ruc_ci.required' => 'El RUC o Cédula de Identidad es obligatorio para facturar.',
            'ruc_ci.unique' => 'Ya existe un cliente registrado con este RUC o CI en su empresa.',
        ];
    }
}
