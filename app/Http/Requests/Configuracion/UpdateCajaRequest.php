<?php

namespace App\Http\Requests\Configuracion;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCajaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->rol?->value === 'admin';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:100'],
            'codigo' => ['nullable', 'string', 'max:20'],
            'punto_expedicion_defecto' => ['required', 'string', 'size:3', 'regex:/^\d{3}$/'],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'activa' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre identificador de la caja es obligatorio.',
            'punto_expedicion_defecto.required' => 'El punto de expedición predeterminado es obligatorio.',
            'punto_expedicion_defecto.regex' => 'El punto de expedición debe tener exactamente 3 dígitos numéricos (ej. 001).',
        ];
    }
}
