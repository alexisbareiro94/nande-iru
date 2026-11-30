<?php

namespace App\Http\Requests\Gastos;

use App\Models\CategoriaGasto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoriaGastoRequest extends FormRequest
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
        $routeParam = $this->route('categoriaGasto') ?? $this->route('categoria_gasto');
        $categoriaId = $routeParam instanceof CategoriaGasto
            ? (int) $routeParam->id
            : (is_numeric($routeParam) ? (int) $routeParam : null);

        return [
            'nombre' => [
                'required',
                'string',
                'max:100',
                Rule::unique('categorias_gasto', 'nombre')
                    ->where('tenant_id', $tenantId)
                    ->ignore($categoriaId),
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
            'nombre.unique' => 'Ya existe otra categoría de gasto con este nombre.',
            'nombre.max' => 'El nombre no debe superar los 100 caracteres.',
        ];
    }
}
