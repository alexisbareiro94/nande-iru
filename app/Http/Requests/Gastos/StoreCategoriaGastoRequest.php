<?php

namespace App\Http\Requests\Gastos;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoriaGastoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = (int) $this->user()?->tenant_id;

        return [
            'nombre' => [
                'required',
                'string',
                'max:100',
                Rule::unique('categorias_gasto', 'nombre')->where('tenant_id', $tenantId),
            ],
            'es_fijo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre de la categoría de gasto es obligatorio.',
            'nombre.unique' => 'Ya existe una categoría de gasto con este nombre.',
            'nombre.max' => 'El nombre no debe superar los 100 caracteres.',
        ];
    }
}
