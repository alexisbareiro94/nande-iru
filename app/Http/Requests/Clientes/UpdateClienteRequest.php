<?php

namespace App\Http\Requests\Clientes;

use App\Enums\TipoCliente;
use App\Models\Cliente;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateClienteRequest extends FormRequest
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
        /** @var Cliente $cliente */
        $cliente = $this->route('cliente');
        $tenantId = (int) $this->user()?->tenant_id;

        return [
            'nombre_razon_social' => ['required', 'string', 'max:180'],
            'tipo_cliente' => ['nullable', new Enum(TipoCliente::class)],
            'ruc_ci' => [
                'nullable',
                'string',
                'max:30',
                Rule::unique('clientes', 'ruc_ci')
                    ->where('tenant_id', $tenantId)
                    ->ignore($cliente->id),
            ],
            'telefono' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'direccion' => ['nullable', 'string', 'max:500'],
            'permite_cuenta_corriente' => ['boolean'],
            'limite_credito' => ['nullable', 'numeric', 'min:0'],
            'notas' => ['nullable', 'string'],
            'activo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre_razon_social.required' => 'El nombre o razón social del cliente es obligatorio.',
            'ruc_ci.unique' => 'Ya existe un cliente registrado con este RUC o CI en su empresa.',
            'email.email' => 'El formato del correo electrónico no es válido.',
            'limite_credito.min' => 'El límite de crédito no puede ser negativo.',
        ];
    }
}
