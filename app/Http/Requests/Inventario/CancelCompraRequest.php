<?php

namespace App\Http\Requests\Inventario;

use Illuminate\Foundation\Http\FormRequest;

class CancelCompraRequest extends FormRequest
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
        return [
            'motivo' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo.required' => 'Debe ingresar un motivo para anular la factura de compra.',
            'motivo.min' => 'El motivo de anulación debe contener al menos 3 caracteres.',
            'motivo.max' => 'El motivo de anulación no puede exceder los 500 caracteres.',
        ];
    }
}
