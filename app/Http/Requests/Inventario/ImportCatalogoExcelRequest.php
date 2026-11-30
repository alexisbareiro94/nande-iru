<?php

namespace App\Http\Requests\Inventario;

use Illuminate\Foundation\Http\FormRequest;

class ImportCatalogoExcelRequest extends FormRequest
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
        return [
            'archivo' => ['required', 'file', 'mimes:xlsx', 'extensions:xlsx', 'max:5120'],
            'actualizar_existentes' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'archivo.required' => 'Debe seleccionar un archivo Excel (.xlsx) para importar.',
            'archivo.file' => 'El archivo enviado no es válido.',
            'archivo.mimes' => 'El archivo debe ser un documento Excel válido en formato .xlsx.',
            'archivo.extensions' => 'Solo se permiten archivos con extensión .xlsx.',
            'archivo.max' => 'El archivo no puede superar los 5 MB.',
        ];
    }
}
