<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CatalogoExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'catalogo' => ['required', 'string', Rule::in(array_keys(config('catalogos', [])))],
            'formato' => ['required', 'string', Rule::in(['pdf', 'excel'])],
        ];
    }

    public function messages(): array
    {
        return [
            'catalogo.required' => 'El catálogo es obligatorio.',
            'catalogo.string' => 'El catálogo debe ser una cadena de texto.',
            'catalogo.in' => 'El catálogo solicitado no existe o no está disponible para exportación.',
            'formato.required' => 'El formato es obligatorio.',
            'formato.string' => 'El formato debe ser una cadena de texto.',
            'formato.in' => 'El formato debe ser pdf o excel.',
        ];
    }
}
