<?php

namespace App\Http\Requests\Caja;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCashMovementDateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fecha_hora' => ['required', 'date', 'before_or_equal:now'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fecha_hora.required' => 'Debe ingresar la nueva fecha y hora.',
            'fecha_hora.date' => 'El formato de fecha y hora no es válido.',
            'fecha_hora.before_or_equal' => 'La fecha y hora no pueden ser posteriores al momento actual.',
            'motivo.max' => 'El motivo no debe superar los 255 caracteres.',
        ];
    }
}
