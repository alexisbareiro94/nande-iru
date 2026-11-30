<?php

namespace App\Http\Requests\Caja;

use Illuminate\Foundation\Http\FormRequest;

class ManualMovementRequest extends FormRequest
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
            'tipo' => ['required', 'string', 'in:ingreso,egreso'],
            'categoria_movimiento' => ['required', 'string', 'max:50'],
            'monto' => ['required', 'numeric', 'min:0.01'],
            'concepto' => ['required', 'string', 'max:255'],
            'metodo_pago' => ['nullable', 'string', 'in:efectivo,transferencia,pos_debito,pos_credito,qr,cheque'],
        ];
    }
}
