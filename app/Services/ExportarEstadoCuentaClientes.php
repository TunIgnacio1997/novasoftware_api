<?php

namespace App\Services;

use App\DTO\EstadoCuentaClientesFiltros;
use App\Reportes\EstadoCuentaClientesReporte;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportarEstadoCuentaClientes
{
    public function __construct(
        private readonly EstadoCuentaClientesReporte $reporte
    ) {}

    public function exportar(
        EstadoCuentaClientesFiltros $filtros,
        string $formato
    ): Response|BinaryFileResponse {
        $filas = $this->reporte->filas([
            'clave' => $filtros->clave,
            'razon_social' => $filtros->razonSocial,
            'telefono' => $filtros->telefono,
            'desde' => $filtros->desde,
            'hasta' => $filtros->hasta,
            'company_id' => $filtros->companyId,
        ]);
        $totales = $this->reporte->totales($filas);
        $nombre = sprintf(
            'estado-cuenta-clientes_%s_%s.',
            $filtros->desde ?? 'todos',
            $filtros->hasta ?? 'todos'
        )
            . ($formato === 'excel' ? 'xlsx' : 'pdf');

        if ($formato === 'excel') {
            return Excel::download(
                $this->reporte->exportacionExcel($filas, $totales),
                $nombre
            );
        }

        return Pdf::loadView($this->reporte->vistaPdf(), [
            'titulo' => $this->reporte->titulo(),
            'columnas' => $this->reporte->columnas(),
            'filas' => $filas,
            'totales' => $totales,
        ])->download($nombre);
    }
}
