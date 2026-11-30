<?php

namespace App\Http\Requests\Liquidaciones;

use App\Enums\MetodoPago;
use App\Enums\TipoLiquidacionSalario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreLiquidacionSalarioRequest extends FormRequest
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
            'empleado_id' => [
                'required',
                'integer',
                Rule::exists('empleados', 'id')->where('tenant_id', $tenantId),
            ],
            'periodo_anio' => ['required', 'integer', 'min:2020', 'max:2050'],
            'periodo_mes' => ['required', 'integer', 'min:1', 'max:12'],
            'tipo' => ['required', new Enum(TipoLiquidacionSalario::class)],
            'fecha_pago' => ['required', 'date'],
            'monto' => ['required', 'numeric', 'min:0.01'],
            'metodo_pago' => ['required', new Enum(MetodoPago::class)],
            'sesion_caja_id' => [
                'nullable',
                'integer',
                Rule::exists('sesiones_caja', 'id')->where('tenant_id', $tenantId),
            ],
            'pagar_con_caja_chica' => ['boolean'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'empleado_id.required' => 'El empleado a liquidar es obligatorio.',
            'empleado_id.exists' => 'El empleado seleccionado no es válido.',
            'periodo_anio.required' => 'El año del periodo es obligatorio.',
            'periodo_mes.required' => 'El mes del periodo es obligatorio.',
            'tipo.required' => 'El tipo de pago / liquidación es obligatorio.',
            'fecha_pago.required' => 'La fecha de pago es obligatoria.',
            'monto.required' => 'El monto es obligatorio.',
            'monto.min' => 'El monto debe ser superior a 0.',
            'metodo_pago.required' => 'El método de pago es obligatorio.',
        ];
    }
}
