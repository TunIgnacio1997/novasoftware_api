<?php

namespace App\Http\Controllers;

use App\Http\Requests\EstadoCuentaClientesRequest;
use App\Http\Resources\EstadoCuentaClienteResource;
use App\Services\ExportarEstadoCuentaClientes;
use App\Services\ObtenerEstadoCuentaClientes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EstadoCuentaClientesController extends Controller
{
    public function __invoke(
        EstadoCuentaClientesRequest $request,
        ObtenerEstadoCuentaClientes $obtenerEstadoCuentaClientes,
        ExportarEstadoCuentaClientes $exportarEstadoCuentaClientes
    ): JsonResponse|Response|BinaryFileResponse {
        abort_unless($request->user()->hasPermission('29', 'view'), 403);

        $filtros = $request->filtros();
        $formato = $request->validated('formato');
        if ($formato !== null) {
            return $exportarEstadoCuentaClientes->exportar($filtros, $formato);
        }

        $reporte = $obtenerEstadoCuentaClientes->ejecutar($filtros);

        return response()->json([
            'titulo' => 'Estado de cuenta de clientes',
            'filtros' => [
                'clave' => $filtros->clave,
                'razon_social' => $filtros->razonSocial,
                'telefono' => $filtros->telefono,
                'desde' => $filtros->desde,
                'hasta' => $filtros->hasta,
            ],
            'items' => EstadoCuentaClienteResource::collection($reporte['items'])->resolve(),
            'totales' => $reporte['totales'],
        ]);
    }
}
