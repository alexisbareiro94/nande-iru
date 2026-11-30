<?php

namespace App\Http\Requests\Facturacion;

use Illuminate\Foundation\Http\FormRequest;

class ConsolidateInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cliente_id' => ['required', 'integer', 'exists:clientes,id'],
            'timbrado' => ['required', 'string', 'max:20'],
            'establecimiento' => ['required', 'string', 'max:3'],
            'punto_expedicion' => ['required', 'string', 'max:3'],
            'numero_factura' => ['required', 'string', 'max:7'],
            'fecha_emision' => ['nullable', 'date'],
            'condicion_venta' => ['nullable', 'string', 'in:contado,credito'],
            'razon_social_impresa' => ['nullable', 'string', 'max:180'],
            'ruc_ci_impreso' => ['nullable', 'string', 'max:30'],
            'orden_ids' => ['required', 'array', 'min:1'],
            'orden_ids.*' => ['required', 'integer', 'exists:ordenes,id'],
        ];
    }
}
