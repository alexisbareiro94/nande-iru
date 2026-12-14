<?php

namespace App\Http\Requests\Facturacion;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccumulateOrdersForBillingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = (int) $this->user()?->tenant_id;

        return [
            'cliente_id' => [
                'required',
                'integer',
                Rule::exists('clientes', 'id')->where('tenant_id', $tenantId),
            ],
            'orden_ids' => ['required', 'array', 'min:1'],
            'orden_ids.*' => [
                'required',
                'integer',
                Rule::exists('ordenes', 'id')->where('tenant_id', $tenantId),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cliente_id.required' => 'Debe seleccionar un cliente para acumular la factura.',
            'cliente_id.exists' => 'El cliente seleccionado no es válido para este taller.',
            'orden_ids.required' => 'Debe seleccionar al menos una orden o venta para acumular.',
            'orden_ids.min' => 'Debe seleccionar al menos una orden o venta para acumular.',
            'orden_ids.*.exists' => 'Una o más órdenes seleccionadas no son válidas.',
        ];
    }
}
