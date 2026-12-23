<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class DashboardVentasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'desde' => ['required', 'date'],
            'hasta' => ['required', 'date', 'after_or_equal:desde'],
            'sucursal_id' => ['nullable', 'integer', 'exists:sucursales,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'desde.required' => 'La fecha desde es obligatoria.',
            'desde.date' => 'La fecha desde debe ser una fecha válida.',
            'hasta.required' => 'La fecha hasta es obligatoria.',
            'hasta.date' => 'La fecha hasta debe ser una fecha válida.',
            'hasta.after_or_equal' => 'La fecha hasta debe ser igual o posterior a la fecha desde.',
            'sucursal_id.integer' => 'La sucursal debe ser válida.',
            'sucursal_id.exists' => 'La sucursal seleccionada no existe.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('desde') || $validator->errors()->has('hasta')) {
                return;
            }

            $desde = Carbon::parse($this->input('desde'));
            $hasta = Carbon::parse($this->input('hasta'));

            if ($desde->diffInDays($hasta) > 365) {
                $validator->errors()->add('hasta', 'El rango de fechas no puede exceder 366 días.');
            }
        });
    }
}
