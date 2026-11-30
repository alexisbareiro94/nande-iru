<?php

namespace App\Http\Requests\Inventario;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustStockRequest extends FormRequest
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

        return [
            'producto_id' => [
                'required',
                'integer',
                Rule::exists('productos', 'id')->where('tenant_id', $tenantId),
            ],
            'tipo' => [
                'required',
                'string',
                Rule::in(['ajuste_positivo', 'ajuste_negativo', 'consumo_interno']),
            ],
            'cantidad' => ['required', 'numeric', 'min:0.01'],
            'motivo' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'producto_id.required' => 'Debe seleccionar un producto.',
            'tipo.required' => 'Debe especificar el tipo de ajuste de inventario.',
            'cantidad.required' => 'La cantidad es obligatoria.',
            'cantidad.min' => 'La cantidad debe ser mayor a 0.',
            'motivo.required' => 'El motivo del ajuste es obligatorio para auditoría del kardex.',
        ];
    }
}
