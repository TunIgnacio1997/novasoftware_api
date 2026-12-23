<?php

namespace App\Reportes;

use App\DTO\EstadoCuentaClientesFiltros;
use App\Reportes\Contracts\Reporte;
use App\Services\ObtenerEstadoCuentaClientes;
use Illuminate\Support\Collection;

class EstadoCuentaClientesReporte implements Reporte
{
    private array $totales = ['clientes' => 0, 'saldo' => 0];

    public function __construct(
        private readonly ObtenerEstadoCuentaClientes $obtenerEstadoCuentaClientes
    ) {}

    public function titulo(): string
    {
        return 'Estado de cuenta de clientes';
    }

    public function columnas(): array
    {
        return [
            ['key' => 'id', 'title' => 'ID', 'align' => 'start'],
            ['key' => 'num_cliente', 'title' => 'Clave', 'align' => 'start'],
            ['key' => 'razon_social', 'title' => 'Razón social', 'align' => 'start'],
            ['key' => 'nombre_comercial', 'title' => 'Nombre comercial', 'align' => 'start'],
            ['key' => 'telefono', 'title' => 'Teléfono', 'align' => 'start'],
            ['key' => 'direccion', 'title' => 'Dirección', 'align' => 'start'],
            ['key' => 'email', 'title' => 'Correo', 'align' => 'start'],
            ['key' => 'saldo', 'title' => 'Saldo', 'align' => 'end'],
        ];
    }

    public function filas(array $filtros): Collection
    {
        $resultado = $this->obtenerEstadoCuentaClientes->ejecutar(
            new EstadoCuentaClientesFiltros(
                $filtros['clave'] ?? null,
                $filtros['razon_social'] ?? null,
                $filtros['telefono'] ?? null,
                $filtros['desde'] ?? null,
                $filtros['hasta'] ?? null,
                (int) $filtros['company_id'],
            )
        );
        $this->totales = $resultado['totales'];

        return $resultado['items'];
    }

    public function totales(Collection $filas): array
    {
        return $this->totales;
    }

    public function exportacionExcel(Collection $filas, array $totales): \App\Exports\ReporteExport
    {
        return new \App\Exports\ReporteExport(
            $this,
            $filas,
            $totales,
            [
                'id' => '',
                'num_cliente' => 'Totales (' . $totales['clientes'] . ' clientes)',
                'razon_social' => '',
                'nombre_comercial' => '',
                'telefono' => '',
                'direccion' => '',
                'email' => '',
                'saldo' => $totales['saldo'],
            ]
        );
    }

    public function vistaPdf(): string
    {
        return 'exports.reporte-estado-cuenta-clientes';
    }
}
