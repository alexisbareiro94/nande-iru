<?php

namespace App\Http\Requests\Inventario;

use App\Enums\ModoMargenPrecio;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkUpdatePricesRequest extends FormRequest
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
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.producto_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('productos', 'id')->where('tenant_id', $tenantId),
            ],
            'items.*.costo_unitario_actual' => ['required', 'numeric', 'min:0'],
            'items.*.precio_venta_sugerido' => ['required', 'numeric', 'min:0'],
            'proveedor_id' => [
                'nullable',
                'integer',
                Rule::exists('proveedores', 'id')->where('tenant_id', $tenantId),
            ],
            'cotizacion_dolar' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            'modo_margen' => ['nullable', 'string', Rule::enum(ModoMargenPrecio::class)],
            'margen_porcentaje' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'redondeo_gs' => ['nullable', 'integer', Rule::in([0, 1000, 5000, 10000])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Seleccione al menos un producto para actualizar.',
            'items.min' => 'Seleccione al menos un producto para actualizar.',
            'items.*.producto_id.exists' => 'Uno de los productos seleccionados no pertenece a su empresa.',
        ];
    }
}
