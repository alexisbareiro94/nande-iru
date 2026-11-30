<?php

namespace App\Http\Requests\Taller;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrdenItemRequest extends FormRequest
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
            'cantidad' => ['nullable', 'numeric', 'min:0.01'],
            'precio_unitario_con_iva' => ['nullable', 'numeric', 'min:0'],
            'descuento_monto' => ['nullable', 'numeric', 'min:0'],
            'tecnico_ejecutor_id' => ['nullable', 'integer', 'exists:empleados,id'],
        ];
    }
}
