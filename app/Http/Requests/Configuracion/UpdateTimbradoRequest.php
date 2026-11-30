<?php

namespace App\Http\Requests\Configuracion;

use App\Models\Timbrado;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTimbradoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->rol?->value === 'admin';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = (int) $this->user()?->tenant_id;
        /** @var Timbrado|string|int $timbrado */
        $timbrado = $this->route('timbrado');
        $timbradoId = $timbrado instanceof Timbrado ? $timbrado->id : (int) $timbrado;

        return [
            'numero_timbrado' => [
                'required',
                'string',
                'max:20',
                'regex:/^\d{6,12}$/',
                Rule::unique('timbrados')
                    ->where('tenant_id', $tenantId)
                    ->where('establecimiento', str_pad((string) $this->input('establecimiento', '001'), 3, '0', STR_PAD_LEFT))
                    ->where('punto_expedicion', str_pad((string) $this->input('punto_expedicion', '001'), 3, '0', STR_PAD_LEFT))
                    ->where('tipo_documento', $this->input('tipo_documento', 'factura'))
                    ->ignore($timbradoId),
            ],
            'establecimiento' => ['required', 'string', 'size:3', 'regex:/^\d{3}$/'],
            'punto_expedicion' => ['required', 'string', 'size:3', 'regex:/^\d{3}$/'],
            'tipo_documento' => ['required', 'string', 'in:factura,recibo,nota_credito'],
            'vigencia_desde' => ['required', 'date'],
            'vigencia_hasta' => ['required', 'date', 'after_or_equal:vigencia_desde'],
            'rango_inicial' => ['required', 'integer', 'min:1'],
            'rango_final' => ['required', 'integer', 'gte:rango_inicial'],
            'numero_actual' => ['nullable', 'integer', 'min:0'],
            'activo' => ['boolean'],
            'es_predeterminado' => ['boolean'],
            'observaciones' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'numero_timbrado.required' => 'El número de timbrado oficial es obligatorio.',
            'numero_timbrado.regex' => 'El timbrado debe estar compuesto solo por dígitos numéricos (6 a 12 dígitos).',
            'numero_timbrado.unique' => 'Ya existe otro talonario registrado con este número de timbrado, establecimiento y punto de expedición.',
            'establecimiento.required' => 'El código de establecimiento es obligatorio (ej. 001).',
            'establecimiento.regex' => 'El establecimiento debe tener 3 dígitos numéricos.',
            'punto_expedicion.required' => 'El punto de expedición es obligatorio (ej. 001).',
            'punto_expedicion.regex' => 'El punto de expedición debe tener 3 dígitos numéricos.',
            'vigencia_desde.required' => 'La fecha de inicio de vigencia es obligatoria.',
            'vigencia_hasta.required' => 'La fecha de fin de vigencia es obligatoria.',
            'vigencia_hasta.after_or_equal' => 'La fecha de fin de vigencia debe ser posterior o igual a la fecha de inicio.',
            'rango_inicial.required' => 'El número inicial del rango autorizado es obligatorio.',
            'rango_final.required' => 'El número final del rango autorizado es obligatorio.',
            'rango_final.gte' => 'El rango final debe ser mayor o igual al rango inicial.',
        ];
    }
}
