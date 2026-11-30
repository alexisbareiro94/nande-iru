<?php

namespace App\Http\Requests\Catalogos;

use App\Enums\TipoCategoria;
use App\Models\Categoria;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoriaRequest extends FormRequest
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
        $categoria = $this->route('categoria');
        $categoriaId = $categoria instanceof Categoria ? $categoria->id : (int) $categoria;

        return [
            'nombre' => [
                'required',
                'string',
                'max:100',
                Rule::unique('categorias', 'nombre')
                    ->where('tenant_id', $tenantId)
                    ->ignore($categoriaId),
            ],
            'tipo' => [
                'required',
                Rule::enum(TipoCategoria::class),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre de la categoría es obligatorio.',
            'nombre.unique' => 'Ya existe una categoría con este nombre en su empresa.',
            'tipo.required' => 'Debe seleccionar el tipo de categoría.',
        ];
    }
}
