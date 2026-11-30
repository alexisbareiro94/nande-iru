<?php

namespace App\Http\Requests\Taller;

use Illuminate\Foundation\Http\FormRequest;

class UploadWorkOrderPhotoRequest extends FormRequest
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
            'foto' => ['required', 'file', 'mimes:jpeg,png,jpg,webp', 'max:10240'],
            'categoria_archivo' => ['required', 'in:ingreso,proceso,egreso'],
        ];
    }
}
