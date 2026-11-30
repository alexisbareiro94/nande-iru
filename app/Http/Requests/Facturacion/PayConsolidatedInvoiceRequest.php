<?php

namespace App\Http\Requests\Facturacion;

use Illuminate\Foundation\Http\FormRequest;

class PayConsolidatedInvoiceRequest extends FormRequest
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
            'sesion_caja_id' => ['required', 'integer', 'exists:sesiones_caja,id'],
            'metodos_pago' => ['required', 'array', 'min:1'],
            'metodos_pago.*.metodo_pago' => ['required', 'string', 'in:efectivo,transferencia,pos_debito,pos_credito,qr,cheque'],
            'metodos_pago.*.monto' => ['required', 'numeric', 'min:0.01'],
            'metodos_pago.*.referencia_comprobante' => ['nullable', 'string', 'max:100'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
