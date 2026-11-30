<?php

namespace App\Http\Requests\Catalogos;

use App\Enums\TipoMarca;
use App\Models\Marca;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateMarcaRequest extends FormRequest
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
        $marca = $this->route('marca');
        $marcaId = $marca instanceof Marca ? $marca->id : (int) $marca;

        return [
            'nombre' => [
                'required',
                'string',
                'max:100',
                Rule::unique('marcas', 'nombre')
                    ->where('tenant_id', $tenantId)
                    ->ignore($marcaId),
            ],
            'tipo' => [
                'nullable',
                new Enum(TipoMarca::class),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre de la marca es obligatorio.',
            'nombre.unique' => 'Ya existe una marca con este nombre en su empresa.',
        ];
    }
}
