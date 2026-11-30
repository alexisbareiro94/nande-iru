<?php

namespace App\Http\Requests\Gastos;

use App\Enums\MetodoPago;
use App\Enums\TasaIva;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreGastoOperativoRequest extends FormRequest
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
            'categoria_gasto_id' => [
                'required',
                'integer',
                Rule::exists('categorias_gasto', 'id')->where('tenant_id', $tenantId),
            ],
            'proveedor_id' => [
                'nullable',
                'integer',
                Rule::exists('proveedores', 'id')->where('tenant_id', $tenantId),
            ],
            'sesion_caja_id' => [
                'nullable',
                'integer',
                Rule::exists('sesiones_caja', 'id')->where('tenant_id', $tenantId),
            ],
            'fecha_gasto' => ['required', 'date'],
            'nro_comprobante' => ['nullable', 'string', 'max:50'],
            'descripcion' => ['required', 'string', 'max:255'],
            'tasa_iva' => ['required', new Enum(TasaIva::class)],
            'monto_total' => ['required', 'numeric', 'min:0.01'],
            'metodo_pago' => ['required', new Enum(MetodoPago::class)],
            'pagar_con_caja_chica' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'categoria_gasto_id.required' => 'La categoría de gasto es obligatoria.',
            'categoria_gasto_id.exists' => 'La categoría de gasto seleccionada no es válida.',
            'fecha_gasto.required' => 'La fecha del gasto es obligatoria.',
            'fecha_gasto.date' => 'La fecha del gasto no tiene un formato válido.',
            'descripcion.required' => 'El concepto o descripción del gasto es obligatorio.',
            'monto_total.required' => 'El monto total del gasto es obligatorio.',
            'monto_total.min' => 'El monto total debe ser mayor a 0.',
            'metodo_pago.required' => 'El método de pago es obligatorio.',
        ];
    }
}
