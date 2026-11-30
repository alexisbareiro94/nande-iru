<?php

namespace App\Http\Requests\Inventario;

use App\Models\CatalogoServicio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCatalogoServicioRequest extends FormRequest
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
        $servicio = $this->route('servicio');
        $servicioId = $servicio instanceof CatalogoServicio ? $servicio->id : (int) $servicio;

        return [
            'nombre' => [
                'required',
                'string',
                'max:150',
                Rule::unique('catalogo_servicios', 'nombre')
                    ->where('tenant_id', $tenantId)
                    ->ignore($servicioId),
            ],
            'codigo' => [
                'nullable',
                'string',
                'max:40',
                Rule::unique('catalogo_servicios', 'codigo')
                    ->where('tenant_id', $tenantId)
                    ->ignore($servicioId),
            ],
            'categoria_id' => [
                'nullable',
                'integer',
                Rule::exists('categorias', 'id')->where('tenant_id', $tenantId),
            ],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'precio_base' => ['required', 'numeric', 'min:0'],
            'costo_operativo_estimado' => ['nullable', 'numeric', 'min:0'],
            'tasa_iva' => ['nullable', 'integer', Rule::in([10, 5, 0])],
            'duracion_estimada_min' => ['nullable', 'integer', 'min:1'],
            'activo' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del servicio es obligatorio.',
            'nombre.unique' => 'Ya existe un servicio con este nombre en su empresa.',
            'precio_base.required' => 'El precio base del servicio es obligatorio.',
        ];
    }
}
