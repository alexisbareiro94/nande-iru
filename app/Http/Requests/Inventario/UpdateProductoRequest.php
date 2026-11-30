<?php

namespace App\Http\Requests\Inventario;

use App\Models\Producto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductoRequest extends FormRequest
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
        $producto = $this->route('producto');
        $productoId = $producto instanceof Producto ? $producto->id : (int) $producto;

        return [
            'nombre' => ['required', 'string', 'max:180'],
            'codigo_sku' => [
                'nullable',
                'string',
                'max:60',
                Rule::unique('productos', 'codigo_sku')
                    ->where('tenant_id', $tenantId)
                    ->ignore($productoId),
            ],
            'medida_cubierta' => ['nullable', 'string', 'max:40'],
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
                'nullable',
                'integer',
                Rule::exists('proveedores', 'id')->where('tenant_id', $tenantId),
            ],
            'costo_unitario_actual' => ['nullable', 'numeric', 'min:0'],
            'precio_venta_sugerido' => ['required', 'numeric', 'min:0'],
            'tasa_iva' => ['nullable', 'integer', Rule::in([10, 5, 0])],
            'stock_minimo' => ['nullable', 'numeric', 'min:0'],
            'especificaciones' => ['nullable', 'array'],
            'activo' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del producto es obligatorio.',
            'precio_venta_sugerido.required' => 'El precio de venta es obligatorio.',
            'codigo_sku.unique' => 'El código SKU ya se encuentra registrado en su empresa.',
        ];
    }
}
