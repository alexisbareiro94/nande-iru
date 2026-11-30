<?php

namespace App\Http\Requests\Configuracion;

use Illuminate\Foundation\Http\FormRequest;

class UpdateEmpresaRequest extends FormRequest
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
        return [
            'nombre_comercial' => ['required', 'string', 'max:150'],
            'razon_social' => ['nullable', 'string', 'max:150'],
            'ruc' => ['required', 'string', 'max:30'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'direccion' => ['nullable', 'string', 'max:500'],
            'correo_empresa' => ['nullable', 'string', 'email', 'max:150'],
            'sitio_web' => ['nullable', 'string', 'max:150'],
            'ciudad' => ['nullable', 'string', 'max:100'],
            'departamento' => ['nullable', 'string', 'max:100'],
            'leyenda_legal_factura' => ['nullable', 'string', 'max:255'],
            'dias_alerta_vencimiento_timbrado' => ['nullable', 'integer', 'min:1', 'max:180'],
            'porcentaje_alerta_agotamiento_timbrado' => ['nullable', 'numeric', 'min:50', 'max:99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre_comercial.required' => 'El nombre comercial de la empresa es obligatorio.',
            'ruc.required' => 'El RUC con dígito verificador es obligatorio para comprobantes legales.',
            'correo_empresa.email' => 'Debe ingresar un formato de correo electrónico válido.',
            'dias_alerta_vencimiento_timbrado.min' => 'El período de alerta debe ser de al menos 1 día.',
            'porcentaje_alerta_agotamiento_timbrado.min' => 'El umbral de agotamiento debe ser al menos del 50%.',
        ];
    }
}
