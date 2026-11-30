<?php

namespace App\Http\Requests\Taller;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrdenItemRequest extends FormRequest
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
            'tipo_item' => ['required', 'in:producto,servicio'],
            'producto_id' => ['nullable', 'integer', 'exists:productos,id', 'required_if:tipo_item,producto'],
            'catalogo_servicio_id' => ['nullable', 'integer', 'exists:catalogo_servicios,id', 'required_if:tipo_item,servicio'],
            'tecnico_ejecutor_id' => ['nullable', 'integer', 'exists:empleados,id'],
            'cantidad' => ['required', 'numeric', 'min:0.01'],
            'precio_unitario_con_iva' => ['nullable', 'numeric', 'min:0'],
            'descuento_monto' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
