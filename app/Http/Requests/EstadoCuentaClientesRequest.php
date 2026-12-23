<?php

namespace App\Http\Requests;

use App\DTO\EstadoCuentaClientesFiltros;
use Illuminate\Foundation\Http\FormRequest;

class EstadoCuentaClientesRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['clave', 'razon_social', 'telefono'] as $campo) {
            $valor = $this->input($campo);
            if (is_string($valor)) {
                $this->merge([$campo => trim($valor)]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'clave' => ['nullable', 'string', 'max:100'],
            'razon_social' => ['nullable', 'string', 'max:100'],
            'telefono' => ['nullable', 'string', 'max:100'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'formato' => ['nullable', 'string', 'in:pdf,excel'],
        ];
    }

    public function filtros(): EstadoCuentaClientesFiltros
    {
        $usuario = $this->user();
        $companyId = $usuario->getAttribute('id_company')
            ?? $usuario->sucursal?->id_company;

        abort_if($companyId === null, 403, 'El usuario no tiene una empresa asignada.');

        $filtros = $this->validated();

        return new EstadoCuentaClientesFiltros(
            $filtros['clave'] ?? null,
            $filtros['razon_social'] ?? null,
            $filtros['telefono'] ?? null,
            $filtros['desde'] ?? null,
            $filtros['hasta'] ?? null,
            (int) $companyId,
        );
    }
}
