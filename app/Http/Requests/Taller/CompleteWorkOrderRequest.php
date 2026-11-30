<?php

namespace App\Http\Requests\Taller;

use Illuminate\Foundation\Http\FormRequest;

class CompleteWorkOrderRequest extends FormRequest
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
            'trabajo_realizado' => ['nullable', 'string', 'max:2000'],
            'proximo_servicio_km' => ['nullable', 'integer', 'min:0'],
            'proximo_servicio_fecha' => ['nullable', 'date'],
            'valores_alineacion' => ['nullable', 'array'],
        ];
    }
}
