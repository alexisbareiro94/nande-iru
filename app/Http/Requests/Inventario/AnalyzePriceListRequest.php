<?php

namespace App\Http\Requests\Inventario;

use App\Enums\ModoMargenPrecio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnalyzePriceListRequest extends FormRequest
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
            'proveedor_id' => [
                'required',
                'integer',
                Rule::exists('proveedores', 'id')->where('tenant_id', $tenantId),
            ],
            'texto_lista' => ['required', 'string', 'max:100000'],
            'cotizacion_dolar' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'modo_margen' => ['required', 'string', Rule::enum(ModoMargenPrecio::class)],
            'margen_porcentaje' => ['required', 'numeric', 'min:0', 'max:500'],
            'redondeo_gs' => ['required', 'integer', Rule::in([0, 1000, 5000, 10000])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'proveedor_id.required' => 'Seleccione un distribuidor para cruzar los precios.',
            'proveedor_id.exists' => 'El distribuidor seleccionado no pertenece a su empresa.',
            'texto_lista.required' => 'Pegue el texto de la lista de precios antes de analizar.',
            'cotizacion_dolar.required' => 'Ingrese la cotización del dólar.',
            'cotizacion_dolar.gt' => 'La cotización del dólar debe ser mayor a cero.',
        ];
    }
}
