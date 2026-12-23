<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreVentaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'almacen' => ['sometimes', 'required', 'integer', 'min:1'],
            'cliente.id' => ['required', 'integer', 'min:1'],
            'total' => ['required', 'numeric', 'min:0'],
            'descuento' => ['sometimes', 'numeric', 'min:0'],
            'referencia' => ['sometimes', 'nullable', 'string', 'max:250'],
            'cambio' => ['sometimes', 'numeric', 'min:0'],
            'productos' => ['required', 'array', 'min:1'],
            'productos.*.id' => ['required', 'integer', 'min:1'],
            'productos.*.totalqty' => ['required', 'numeric', 'gt:0'],
            'productos.*.punitario' => ['required', 'numeric', 'min:0'],
            'productos.*.total' => ['required', 'numeric', 'min:0'],
            'productos.*.um' => ['required', 'string', 'max:20'],
            'productos.*.cantidad2' => ['sometimes', 'numeric', 'min:0'],
            'productos.*.centregada' => ['sometimes', 'numeric', 'min:0'],
            'productos.*.centregada2' => ['sometimes', 'numeric', 'min:0'],
            'productos.*.isCore' => ['sometimes', 'boolean'],
            'tiposPago' => ['present', 'array'],
            'tiposPago.*.id' => ['required', 'integer', 'min:1'],
            'tiposPago.*.paga' => ['required', 'numeric', 'min:0'],
            'tiposPago.*.saldo' => ['sometimes', 'numeric', 'min:0'],
            'tiposPago.*.descripcion' => ['sometimes', 'nullable', 'string'],
            'tiposPago.*.notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
