<?php

namespace App\Http\Requests\Taller;

use App\Models\Vehiculo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuickRegisterClientVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin', 'jefe_taller', 'cajero', 'vendedor') ?? false;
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
        $tenantId = (int) $this->user()?->tenant_id;
        $maxYear = (int) date('Y') + 1;

        return [
            'cliente_id' => [
                'nullable',
                'integer',
                Rule::exists('clientes', 'id')->where('tenant_id', $tenantId),
            ],
            'mecanico_id' => [
                'nullable',
                'integer',
                Rule::exists('clientes', 'id')->where('tenant_id', $tenantId),
            ],
            'mecanico_nombre' => [
                'nullable',
                'string',
                'max:150',
            ],
            'mecanico_telefono' => [
                'nullable',
                'string',
                'max:30',
            ],
            'nombre_razon_social' => [
                'required_without:cliente_id',
                'nullable',
                'string',
                'max:180',
            ],
            'ruc_ci' => [
                'nullable',
                'string',
                'max:30',
            ],
            'telefono' => [
                'nullable',
                'string',
                'max:30',
            ],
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
                Rule::unique('vehiculos', 'patente')->where('tenant_id', $tenantId),
            ],
            'modelo' => [
                'required',
                'string',
                'max:100',
            ],
            'anio' => [
                'nullable',
                'integer',
                'min:1950',
                'max:'.$maxYear,
            ],
            'color' => [
                'nullable',
                'string',
                'max:40',
            ],
            'kilometraje_actual' => [
                'nullable',
                'integer',
                'min:0',
            ],
            'medida_cubierta_habitual' => [
                'nullable',
                'string',
                'max:30',
            ],
            'observaciones' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre_razon_social.required_without' => 'El nombre o razón social del cliente es obligatorio.',
            'mecanico_id.exists' => 'El mecánico o taller seleccionado no es válido.',
            'patente.required' => 'La chapa o patente del vehículo es obligatoria.',
            'patente.unique' => 'Ya existe un vehículo registrado con esta chapa o patente en su empresa.',
            'modelo.required' => 'El modelo del vehículo es obligatorio.',
            'marca_id.exists' => 'La marca de vehículo seleccionada no es válida.',
            'kilometraje_actual.min' => 'El kilometraje no puede ser negativo.',
        ];
    }
}
