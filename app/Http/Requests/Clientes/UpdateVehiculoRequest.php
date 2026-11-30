<?php

namespace App\Http\Requests\Clientes;

use App\Models\Vehiculo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateVehiculoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canMutateOperationalCatalogs() ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('patente')) {
            $this->merge([
                'patente' => Vehiculo::normalizarPatente((string) $this->input('patente')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Vehiculo $vehiculo */
        $vehiculo = $this->route('vehiculo');
        $tenantId = (int) $this->user()?->tenant_id;
        $maxYear = (int) date('Y') + 1;

        return [
            'cliente_id' => [
                'required',
                'integer',
                Rule::exists('clientes', 'id')->where('tenant_id', $tenantId),
            ],
            'mecanico_id' => [
                'nullable',
                'integer',
                Rule::exists('clientes', 'id')->where('tenant_id', $tenantId),
            ],
            'mecanico_nombre' => ['nullable', 'string', 'max:150'],
            'mecanico_telefono' => ['nullable', 'string', 'max:30'],
            'marca_id' => [
                'nullable',
                'integer',
                Rule::exists('marcas', 'id')->where('tenant_id', $tenantId),
            ],
            'patente' => [
                'required',
                'string',
                'min:3',
                'max:15',
                Rule::unique('vehiculos', 'patente')
                    ->where('tenant_id', $tenantId)
                    ->ignore($vehiculo->id),
            ],
            'modelo' => ['required', 'string', 'max:100'],
            'anio' => ['nullable', 'integer', 'min:1950', 'max:'.$maxYear],
            'color' => ['nullable', 'string', 'max:40'],
            'medida_cubierta_habitual' => ['nullable', 'string', 'max:30'],
            'kilometraje_actual' => ['nullable', 'integer', 'min:0'],
            'observaciones' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cliente_id.required' => 'Debe asociar el vehículo al cliente propietario / dueño.',
            'cliente_id.exists' => 'El cliente propietario seleccionado no es válido.',
            'mecanico_id.exists' => 'El mecánico o taller seleccionado no es válido.',
            'patente.required' => 'La chapa o patente es obligatoria.',
            'patente.unique' => 'Ya existe un vehículo registrado con esta chapa o patente en su empresa.',
            'modelo.required' => 'El modelo del vehículo es obligatorio.',
            'kilometraje_actual.min' => 'El kilometraje no puede ser negativo.',
        ];
    }
}
