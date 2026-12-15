<?php

namespace App\Http\Requests\Taller;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkOrderMetadataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin', 'jefe_taller', 'cajero') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (['cliente_id', 'vehiculo_id', 'tecnico_principal_id', 'kilometraje_ingreso', 'proximo_servicio_km', 'proximo_servicio_fecha'] as $field) {
            if ($this->input($field) === '' || $this->input($field) === 'null') {
                $merge[$field] = null;
            }
        }

        if (! empty($merge)) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = (int) $this->user()?->tenant_id;

        return [
            'cliente_id' => [
                'nullable',
                'integer',
                Rule::exists('clientes', 'id')->where('tenant_id', $tenantId),
            ],
            'vehiculo_id' => [
                'nullable',
                'integer',
                Rule::exists('vehiculos', 'id')->where('tenant_id', $tenantId),
            ],
            'tecnico_principal_id' => [
                'nullable',
                'integer',
                Rule::exists('empleados', 'id')->where('tenant_id', $tenantId),
            ],
            'kilometraje_ingreso' => ['nullable', 'integer', 'min:0'],
            'diagnostico_ingreso' => ['nullable', 'string', 'max:1000'],
            'trabajo_realizado' => ['nullable', 'string', 'max:2000'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'proximo_servicio_km' => ['nullable', 'integer', 'min:0'],
            'proximo_servicio_fecha' => ['nullable', 'date'],
            'valores_alineacion' => ['nullable', 'array'],
            'item_tecnicos' => ['nullable', 'array'],
            'item_tecnicos.*.id' => ['required_with:item_tecnicos', 'integer'],
            'item_tecnicos.*.tecnico_ejecutor_id' => [
                'nullable',
                'integer',
                Rule::exists('empleados', 'id')->where('tenant_id', $tenantId),
            ],
            'marcar_ficha_completa' => ['nullable', 'boolean'],
        ];
    }
}
