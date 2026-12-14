<?php

namespace App\Http\Requests\Facturacion;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UnaccumulateOrdersForBillingRequest extends FormRequest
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
            'orden_ids.required' => 'Debe seleccionar al menos una orden para quitar de la acumulación.',
            'orden_ids.min' => 'Debe seleccionar al menos una orden para quitar de la acumulación.',
            'orden_ids.*.exists' => 'Una o más órdenes seleccionadas no son válidas.',
        ];
    }
}
