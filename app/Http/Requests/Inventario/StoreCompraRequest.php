<?php

namespace App\Http\Requests\Inventario;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompraRequest extends FormRequest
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

        return [
            'proveedor_id' => [
                'required',
                'integer',
                Rule::exists('proveedores', 'id')->where('tenant_id', $tenantId),
            ],
            'nro_factura_compra' => ['required', 'string', 'max:50'],
            'fecha_compra' => ['required', 'date'],
            'fecha_vencimiento' => ['nullable', 'date'],
            'condicion_compra' => ['nullable', 'string', Rule::in(['contado', 'credito'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.producto_id' => [
                'required',
                'integer',
                Rule::exists('productos', 'id')->where('tenant_id', $tenantId),
            ],
            'items.*.cantidad' => ['required', 'numeric', 'min:0.01'],
            'items.*.costo_unitario_compra' => ['required', 'numeric', 'min:0'],
            'items.*.tasa_iva' => ['nullable', 'integer', Rule::in([10, 5, 0])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'proveedor_id.required' => 'Debe seleccionar un proveedor para la factura de compra.',
            'nro_factura_compra.required' => 'El número de factura de compra es obligatorio.',
            'fecha_compra.required' => 'La fecha de compra es obligatoria.',
            'items.required' => 'Debe agregar al menos un ítem a la factura de compra.',
            'items.min' => 'Debe agregar al menos un ítem a la factura de compra.',
            'items.*.producto_id.required' => 'Debe seleccionar un producto para cada ítem.',
            'items.*.cantidad.min' => 'La cantidad debe ser mayor a 0.',
            'items.*.costo_unitario_compra.min' => 'El costo unitario no puede ser negativo.',
        ];
    }
}
