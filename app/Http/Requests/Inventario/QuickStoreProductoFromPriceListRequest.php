<?php

namespace App\Http\Requests\Inventario;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuickStoreProductoFromPriceListRequest extends FormRequest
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
            'nombre' => ['required', 'string', 'max:180'],
            'codigo_sku' => [
                'nullable',
                'string',
                'max:60',
                Rule::unique('productos', 'codigo_sku')->where('tenant_id', $tenantId),
            ],
            'medida_cubierta' => ['required', 'string', 'max:40'],
            'categoria_id' => [
                'nullable',
                'integer',
                Rule::exists('categorias', 'id')->where('tenant_id', $tenantId),
            ],
            'marca_id' => [
                'nullable',
                'integer',
                Rule::exists('marcas', 'id')->where('tenant_id', $tenantId),
            ],
            'proveedor_habitual_id' => [
                'required',
                'integer',
                Rule::exists('proveedores', 'id')->where('tenant_id', $tenantId),
            ],
            'costo_unitario_actual' => ['required', 'numeric', 'min:0'],
            'precio_venta_sugerido' => ['required', 'numeric', 'min:0'],
            'tasa_iva' => ['nullable', 'integer', Rule::in([10, 5, 0])],
            'stock_minimo' => ['nullable', 'numeric', 'min:0'],
            'stock_inicial' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del producto es obligatorio.',
            'medida_cubierta.required' => 'La medida de la cubierta es obligatoria.',
            'proveedor_habitual_id.required' => 'El distribuidor es obligatorio.',
            'costo_unitario_actual.required' => 'El costo de compra es obligatorio.',
            'precio_venta_sugerido.required' => 'El precio de venta es obligatorio.',
            'codigo_sku.unique' => 'El código SKU ya se encuentra registrado en su empresa.',
        ];
    }
}
