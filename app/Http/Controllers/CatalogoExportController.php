<?php

namespace App\Http\Controllers;

use App\Exports\CatalogoExport;
use App\Http\Requests\CatalogoExportRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class CatalogoExportController extends Controller
{
    public function __invoke(CatalogoExportRequest $request)
    {
        $validated = $request->validated();
        $catalogo = $validated['catalogo'];
        $definicion = config("catalogos.{$catalogo}");

        if (! is_array($definicion)) {
            throw ValidationException::withMessages([
                'catalogo' => 'El catálogo solicitado no existe o no está disponible para exportación.',
            ]);
        }

        $nombreArchivo = $catalogo.'_'.now()->format('Y-m-d');

        if ($validated['formato'] === 'excel') {
            return Excel::download(
                new CatalogoExport($definicion['model'], $definicion['columnas'], $definicion['encabezados']),
                $nombreArchivo.'.xlsx'
            );
        }

        $modelo = $definicion['model'];
        $filas = $modelo::query()->get($definicion['columnas']);

        return Pdf::loadView('exports.catalogo', [
            'titulo' => $definicion['titulo'],
            'columnas' => $definicion['columnas'],
            'encabezados' => $definicion['encabezados'],
            'filas' => $filas,
        ])->download($nombreArchivo.'.pdf');
    }
}
