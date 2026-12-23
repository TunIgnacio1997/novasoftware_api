<?php

namespace App\Http\Controllers;

use App\Exports\ReporteExport;
use App\Http\Requests\ReporteRequest;
use App\Reportes\Contracts\Reporte;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ReporteController extends Controller
{
    public function show(ReporteRequest $request, string $slug)
    {
        $clase = config('reportes')[$slug] ?? null;
        abort_unless(is_string($clase) && class_exists($clase), 404);

        $reporte = app($clase);
        abort_unless($reporte instanceof Reporte, 500, 'La clase configurada no implementa el contrato de reportes.');

        $usuario = $request->user();
        abort_unless($usuario->hasPermission('reportes', 'view'), 403);

        $filtros = $request->validated();
        unset($filtros['formato']);

        $rol = mb_strtolower(trim(($usuario->role ?? $usuario->rol)?->name ?? ''));
        $esAdministrador = in_array($rol, [
            'admin',
            'administrador',
            'super admin',
            'super administrador',
        ], true);

        if (! $esAdministrador) {
            $sucursalPermitida = (int) ($usuario->sucursal_id ?? 0);
            if (isset($filtros['sucursal_id']) && (int) $filtros['sucursal_id'] !== $sucursalPermitida) {
                abort(403, 'No tiene acceso a la sucursal solicitada.');
            }
            $filtros['sucursal_id'] = $sucursalPermitida;
        }

        $filas = $reporte->filas($filtros);
        $totales = $reporte->totales($filas);
        $filtrosRespuesta = method_exists($reporte, 'filtrosRespuesta')
            ? $reporte->filtrosRespuesta($filtros)
            : [
                'desde' => $filtros['desde'],
                'hasta' => $filtros['hasta'],
                'agrupar' => $filtros['agrupar'],
                'sucursal' => isset($request->validated()['sucursal_id'])
                    ? DB::table('sucursales')->where('id', $filtros['sucursal_id'])->value('nombre')
                    : ($esAdministrador ? null : $usuario->sucursal?->nombre),
                'vendedor' => isset($filtros['vendedor_id'])
                    ? DB::table('vendedores')->where('id', $filtros['vendedor_id'])->value('nombre')
                    : null,
            ];
        $generadoEn = now()->format('Y-m-d H:i:s');

        if ($request->input('formato') === 'pdf') {
            $vista = method_exists($reporte, 'vistaPdf')
                ? $reporte->vistaPdf()
                : 'exports.reporte';
            $datosPdf = method_exists($reporte, 'datosPdf')
                ? $reporte->datosPdf($filas, $totales, $filtros, $filtrosRespuesta, $usuario)
                : [
                    'titulo' => $reporte->titulo(),
                    'desde' => $filtros['desde'],
                    'hasta' => $filtros['hasta'],
                    'filtros' => $filtrosRespuesta,
                    'columnas' => $reporte->columnas(),
                    'filas' => $filas,
                    'totales' => $totales,
                    'generadoEn' => $generadoEn,
                    'usuario' => $usuario->name,
                ];
            $pdf = Pdf::loadView($vista, $datosPdf)
                ->setPaper('a4', count($reporte->columnas()) > 6 ? 'landscape' : 'portrait');

            return $pdf->download($this->nombreArchivo($slug, $filtros, 'pdf'));
        }

        if ($request->input('formato') === 'excel') {
            $exportacion = method_exists($reporte, 'exportacionExcel')
                ? $reporte->exportacionExcel($filas, $totales, $filtros, $filtrosRespuesta)
                : new ReporteExport($reporte, $filas, $totales);

            return Excel::download(
                $exportacion,
                $this->nombreArchivo($slug, $filtros, 'xlsx')
            );
        }

        if (method_exists($reporte, 'respuesta')) {
            return response()->json(
                $reporte->respuesta($filas, $totales, $filtrosRespuesta)
            );
        }

        $respuesta = [
            'titulo' => $reporte->titulo(),
            'filtros' => $filtrosRespuesta,
            'columnas' => $reporte->columnas(),
            'filas' => $filas->all(),
            'totales' => $totales,
            'generado_en' => $generadoEn,
        ];

        return $this->respuestaJsonDecimal($respuesta);
    }

    private function nombreArchivo(string $slug, array $filtros, string $extension): string
    {
        return sprintf(
            '%s_%s_%s.%s',
            preg_replace('/[^a-z0-9-]/i', '', $slug),
            $filtros['desde'],
            $filtros['hasta'],
            $extension
        );
    }

    private function respuestaJsonDecimal(array $respuesta): JsonResponse
    {
        $reemplazos = [];
        $monetarios = [
            'subtotal',
            'descuentos',
            'impuestos',
            'total',
            'ticket_promedio',
            'devoluciones',
            'notas_credito',
            'ventas_netas',
        ];

        foreach ($respuesta['filas'] as &$fila) {
            foreach ($monetarios as $campo) {
                $fila[$campo] = $this->marcadorDecimal($fila[$campo], $reemplazos);
            }
        }
        unset($fila);

        foreach ($monetarios as $campo) {
            $respuesta['totales'][$campo] = $this->marcadorDecimal(
                $respuesta['totales'][$campo],
                $reemplazos
            );
        }

        $json = json_encode(
            $respuesta,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        foreach ($reemplazos as $marcador => $decimal) {
            $json = str_replace('"' . $marcador . '"', $decimal, $json);
        }

        return new JsonResponse($json, 200, [], 0, true);
    }

    private function marcadorDecimal(string $decimal, array &$reemplazos): string
    {
        $marcador = '__REPORTE_DECIMAL_' . bin2hex(random_bytes(8)) . '__';
        $reemplazos[$marcador] = $decimal;

        return $marcador;
    }
}
