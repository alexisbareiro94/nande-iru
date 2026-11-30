<?php

namespace App\Http\Requests\Caja;

use Illuminate\Foundation\Http\FormRequest;

class ApplyDiscountRequest extends FormRequest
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
        return [
            'tipo_descuento' => ['nullable', 'string', 'in:items,total'],
            'descuento_total' => ['nullable', 'numeric', 'min:0'],
            'porcentaje_total' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items' => ['nullable', 'array'],
            'items.*.id' => ['required_with:items', 'integer', 'exists:orden_items,id'],
            'items.*.descuento_monto' => ['required_with:items', 'numeric', 'min:0'],
        ];
    }
}
