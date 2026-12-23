<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class ReporteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'agrupar' => $this->input('agrupar', 'dia'),
            'formato' => $this->input('formato', 'json'),
        ]);
    }

    public function rules(): array
    {
        $reglas = [
            'desde' => ['required', 'date'],
            'hasta' => ['required', 'date', 'after_or_equal:desde'],
            'agrupar' => ['required', 'string', 'in:dia,semana,mes'],
            'sucursal_id' => ['nullable', 'integer', 'exists:sucursales,id'],
            'vendedor_id' => ['nullable', 'integer', 'exists:vendedores,id'],
            'formato' => ['required', 'string', 'in:json,pdf,excel'],
        ];

        $slug = $this->route('slug');
        $clase = config('reportes.' . $slug);
        if (is_string($clase) && class_exists($clase)) {
            $reporte = app($clase);
            if (method_exists($reporte, 'reglas')) {
                $reglas = array_merge($reglas, $reporte->reglas());
            }
        }

        return $reglas;
    }

    public function messages(): array
    {
        return [
            'desde.required' => 'La fecha desde es obligatoria.',
            'desde.date' => 'La fecha desde debe ser una fecha válida.',
            'hasta.required' => 'La fecha hasta es obligatoria.',
            'hasta.date' => 'La fecha hasta debe ser una fecha válida.',
            'hasta.after_or_equal' => 'La fecha hasta debe ser igual o posterior a la fecha desde.',
            'agrupar.required' => 'El agrupamiento es obligatorio.',
            'agrupar.in' => 'El agrupamiento debe ser dia, semana o mes.',
            'sucursal_id.integer' => 'La sucursal debe ser válida.',
            'sucursal_id.exists' => 'La sucursal seleccionada no existe.',
            'vendedor_id.integer' => 'El vendedor debe ser válido.',
            'vendedor_id.exists' => 'El vendedor seleccionado no existe.',
            'folio_venta.string' => 'El folio de venta debe ser texto.',
            'folio_venta.max' => 'El folio de venta no puede exceder 20 caracteres.',
            'cliente_id.integer' => 'El cliente debe ser válido.',
            'cliente_id.exists' => 'El cliente seleccionado no existe.',
            'nombre_cliente.string' => 'El nombre del cliente debe ser texto.',
            'nombre_cliente.max' => 'El nombre del cliente no puede exceder 90 caracteres.',
            'tipo_pago_id.integer' => 'El tipo de pago debe ser válido.',
            'tipo_pago_id.exists' => 'El tipo de pago seleccionado no existe.',
            'formato.required' => 'El formato es obligatorio.',
            'formato.in' => 'El formato debe ser json, pdf o excel.',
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
