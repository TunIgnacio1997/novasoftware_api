<?php

namespace App\Reportes;

use App\Exports\ReporteExport;
use App\Reportes\Contracts\Reporte;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class VentasClientes implements Reporte
{
    private array $resumenTiposPago = [];

    private array $totalesReporte = [
        'subtotal' => 0,
        'iva' => 0,
        'total' => 0,
    ];

    public function titulo(): string
    {
        return 'Ventas por cliente';
    }

    public function columnas(): array
    {
        return [
            ['key' => 'folio_venta', 'title' => 'Folio', 'align' => 'start'],
            ['key' => 'tipo_pago', 'title' => 'Tipo de pago', 'align' => 'start'],
            ['key' => 'fecha', 'title' => 'Fecha', 'align' => 'start'],
            ['key' => 'cliente', 'title' => 'Cliente', 'align' => 'start'],
            ['key' => 'subtotal', 'title' => 'Subtotal', 'align' => 'end'],
            ['key' => 'iva', 'title' => 'IVA', 'align' => 'end'],
            ['key' => 'total_pago', 'title' => 'Total del pago', 'align' => 'end'],
            ['key' => 'notas', 'title' => 'Notas', 'align' => 'start'],
        ];
    }

    public function reglas(): array
    {
        return [
            'folio_venta' => ['nullable', 'string', 'max:20'],
            'cliente_id' => ['nullable', 'integer', 'exists:customers,id'],
            'nombre_cliente' => ['nullable', 'string', 'max:90'],
            'tipo_pago_id' => ['nullable', 'integer', 'exists:tipos_pago,id'],
        ];
    }

    public function filas(array $filtros): Collection
    {
        $consulta = $this->consultaPagos($filtros);
        $filas = (clone $consulta)
            ->orderByRaw('COALESCE(tp.orden, 2147483647)')
            ->orderByDesc('v.folio_venta')
            ->orderBy('p.id')
            ->get()
            ->map(static fn (object $fila): array => [
                'pago_id' => (int) $fila->pago_id,
                'tipo_pago_id' => (int) $fila->tipo_pago_id,
                'folio_venta' => $fila->folio_venta,
                'tipo_pago' => $fila->tipo_pago,
                'fecha' => $fila->fecha,
                'cliente' => $fila->cliente,
                'subtotal' => (float) $fila->subtotal,
                'iva' => (float) $fila->iva,
                'total_pago' => (float) $fila->total_pago,
                'notas' => $fila->notas,
            ]);

        $agrupados = DB::query()
            ->fromSub($this->consultaPagos($filtros), 'pagos')
            ->select('tipo_pago_id', 'tipo_pago')
            ->selectRaw('SUM(subtotal) as subtotal')
            ->selectRaw('SUM(iva) as iva')
            ->selectRaw('SUM(total_pago) as total')
            ->groupBy('tipo_pago_id', 'tipo_pago')
            ->get()
            ->keyBy('tipo_pago_id');

        $tiposPago = DB::table('tipos_pago')
            ->orderBy('orden')
            ->orderBy('id')
            ->get(['id', 'descripcion']);
        $idsTiposCatalogo = $tiposPago->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $this->resumenTiposPago = $tiposPago
            ->map(function (object $tipo) use ($agrupados): array {
                $totales = $agrupados->get($tipo->id);

                return [
                    'tipo_pago_id' => (int) $tipo->id,
                    'tipo_pago' => $tipo->descripcion ?? 'Sin tipo de pago',
                    'subtotal' => (float) ($totales->subtotal ?? 0),
                    'iva' => (float) ($totales->iva ?? 0),
                    'total' => (float) ($totales->total ?? 0),
                ];
            })
            ->all();

        foreach ($agrupados as $id => $totales) {
            if (in_array((int) $id, $idsTiposCatalogo, true)) {
                continue;
            }

            $this->resumenTiposPago[] = [
                'tipo_pago_id' => (int) $id,
                'tipo_pago' => $totales->tipo_pago ?? 'Sin tipo de pago',
                'subtotal' => (float) $totales->subtotal,
                'iva' => (float) $totales->iva,
                'total' => (float) $totales->total,
            ];
        }

        $totales = DB::query()
            ->fromSub($this->consultaPagos($filtros), 'pagos')
            ->selectRaw('COALESCE(SUM(subtotal), 0) as subtotal')
            ->selectRaw('COALESCE(SUM(iva), 0) as iva')
            ->selectRaw('COALESCE(SUM(total_pago), 0) as total')
            ->first();

        $this->totalesReporte = [
            'subtotal' => (float) $totales->subtotal,
            'iva' => (float) $totales->iva,
            'total' => (float) $totales->total,
        ];

        return $filas;
    }

    public function totales(Collection $filas): array
    {
        return $this->totalesReporte;
    }

    public function filtrosRespuesta(array $filtros): array
    {
        $cliente = isset($filtros['cliente_id'])
            ? DB::table('customers')
                ->where('id', $filtros['cliente_id'])
                ->selectRaw("COALESCE(NULLIF(nombre_comercial, ''), razon_social) as nombre")
                ->value('nombre')
            : null;

        return [
            'desde' => $filtros['desde'],
            'hasta' => $filtros['hasta'],
            'folio_venta' => $filtros['folio_venta'] ?? null,
            'cliente_id' => $filtros['cliente_id'] ?? null,
            'cliente' => $cliente,
            'nombre_cliente' => $filtros['nombre_cliente'] ?? null,
            'tipo_pago_id' => $filtros['tipo_pago_id'] ?? null,
            'tipo_pago' => isset($filtros['tipo_pago_id'])
                ? DB::table('tipos_pago')->where('id', $filtros['tipo_pago_id'])->value('descripcion')
                : null,
            'vendedor_id' => $filtros['vendedor_id'] ?? null,
            'vendedor' => isset($filtros['vendedor_id'])
                ? DB::table('vendedores')->where('id', $filtros['vendedor_id'])->value('nombre')
                : null,
            'sucursal_id' => $filtros['sucursal_id'] ?? null,
            'sucursal' => isset($filtros['sucursal_id'])
                ? DB::table('sucursales')->where('id', $filtros['sucursal_id'])->value('nombre')
                : null,
        ];
    }

    public function respuesta(
        Collection $filas,
        array $totales,
        array $filtrosRespuesta
    ): array {
        $filasPorTipo = [];
        foreach ($filas as $fila) {
            $filasPorTipo[$fila['tipo_pago_id']][] = $fila;
        }

        $grupos = [];
        foreach ($this->resumenTiposPago as $resumen) {
            $grupos[] = [
                'tipo_pago_id' => $resumen['tipo_pago_id'],
                'tipo_pago' => $resumen['tipo_pago'],
                'filas' => $filasPorTipo[$resumen['tipo_pago_id']] ?? [],
                'subtotal' => [
                    'subtotal' => $resumen['subtotal'],
                    'iva' => $resumen['iva'],
                    'total' => $resumen['total'],
                ],
            ];
        }

        return [
            'titulo' => $this->titulo(),
            'filtros' => $filtrosRespuesta,
            'columnas' => $this->columnas(),
            'grupos' => $grupos,
            'resumen_tipos_pago' => $this->resumenTiposPago,
            'totales' => $totales,
        ];
    }

    public function vistaPdf(): string
    {
        return 'exports.reporte-ventas-clientes';
    }

    public function datosPdf(
        Collection $filas,
        array $totales,
        array $filtros,
        array $filtrosRespuesta,
        object $usuario
    ): array {
        return [
            'titulo' => $this->titulo(),
            'filtros' => $filtrosRespuesta,
            'columnas' => $this->columnas(),
            'grupos' => $this->grupos($filas),
            'totales' => $totales,
            'encabezado' => $this->encabezadoExportacion($filtros, $filtrosRespuesta),
            'generadoEn' => now()->format('Y-m-d H:i:s'),
            'usuario' => $usuario->name,
            'sinResultados' => $filas->isEmpty(),
        ];
    }

    public function exportacionExcel(
        Collection $filas,
        array $totales,
        array $filtros,
        array $filtrosRespuesta
    ): ReporteExport {
        $filasExcel = collect();

        if ($filas->isNotEmpty()) {
            $porTipo = [];
            foreach ($filas as $fila) {
                $porTipo[$fila['tipo_pago_id']][] = $fila;
            }

            foreach ($this->resumenTiposPago as $resumen) {
                $pagos = $porTipo[$resumen['tipo_pago_id']] ?? [];
                if ($pagos === []) {
                    continue;
                }

                foreach ($pagos as $pago) {
                    unset($pago['pago_id'], $pago['tipo_pago_id']);
                    $filasExcel->push($pago);
                }

                $filasExcel->push([
                    'folio_venta' => 'Subtotal',
                    'tipo_pago' => $resumen['tipo_pago'],
                    'fecha' => '',
                    'cliente' => '',
                    'subtotal' => $resumen['subtotal'],
                    'iva' => $resumen['iva'],
                    'total_pago' => $resumen['total'],
                    'notas' => '',
                ]);
            }
        }

        return new ReporteExport(
            $this,
            $filasExcel,
            $totales,
            [
                'folio_venta' => 'Totales',
                'tipo_pago' => '',
                'fecha' => '',
                'cliente' => '',
                'subtotal' => $totales['subtotal'],
                'iva' => $totales['iva'],
                'total_pago' => $totales['total'],
                'notas' => '',
            ],
            $this->encabezadoExportacion($filtros, $filtrosRespuesta)
        );
    }

    public function encabezadoExportacion(array $filtros, array $filtrosRespuesta): array
    {
        $empresa = DB::table('company')->orderBy('id')->first([
            'id',
            'conceptnamecompany',
            'direccion',
            'logo',
        ]);
        $sucursal = isset($filtros['sucursal_id'])
            ? DB::table('sucursales')
                ->where('id', $filtros['sucursal_id'])
                ->first(['nombre', 'direccion', 'tel', 'tel2', 'logo'])
            : null;

        $telefonos = $sucursal !== null
            ? [$sucursal->tel, $sucursal->tel2]
            : DB::table('sucursales')
                ->when($empresa !== null, fn ($query) => $query->where('id_company', $empresa->id))
                ->orderBy('id')
                ->get(['tel', 'tel2'])
                ->flatMap(static fn (object $fila): array => [$fila->tel, $fila->tel2])
                ->all();
        $telefonos = array_values(array_unique(array_filter(
            array_map(static fn ($telefono): string => trim((string) $telefono), $telefonos)
        )));

        $logo = $sucursal->logo ?? $empresa->logo ?? null;

        return [
            'nombre' => $sucursal->nombre ?? $empresa->conceptnamecompany ?? null,
            'direccion' => $sucursal->direccion ?? $empresa->direccion ?? null,
            'telefonos' => implode(' / ', $telefonos),
            'logo_data_uri' => $this->logoDataUri($logo),
            'logo_path' => $this->logoPath($logo),
            'titulo' => $this->titulo(),
            'desde' => $filtrosRespuesta['desde'],
            'hasta' => $filtrosRespuesta['hasta'],
            'filtros' => $this->textoFiltros($filtrosRespuesta),
        ];
    }

    private function grupos(Collection $filas): array
    {
        $filasPorTipo = [];
        foreach ($filas as $fila) {
            $filasPorTipo[$fila['tipo_pago_id']][] = $fila;
        }

        return array_map(function (array $resumen) use ($filasPorTipo): array {
            return [
                'tipo_pago_id' => $resumen['tipo_pago_id'],
                'tipo_pago' => $resumen['tipo_pago'],
                'filas' => $filasPorTipo[$resumen['tipo_pago_id']] ?? [],
                'subtotal' => [
                    'subtotal' => $resumen['subtotal'],
                    'iva' => $resumen['iva'],
                    'total' => $resumen['total'],
                ],
            ];
        }, $this->resumenTiposPago);
    }

    private function consultaPagos(array $filtros): Builder
    {
        $baseGravable = 'CASE WHEN (1 + COALESCE(v.iva_aplicado, 0) / 100.0) = 0'
            . ' THEN COALESCE(p.monto_aplicado, 0)'
            . ' ELSE ROUND(COALESCE(p.monto_aplicado, 0)'
            . ' / (1 + COALESCE(v.iva_aplicado, 0) / 100.0), 2) END';

        $consulta = DB::table('detalle_venta_pago as p')
            ->join('ventas as v', 'v.id_venta', '=', 'p.id_venta')
            ->join('estatus as e', function ($join): void {
                $join->on('e.id', '=', 'v.id_estatus')
                    ->where('e.descripcion', '=', 'Completado')
                    ->where('e.tipo', '=', 'venta');
            })
            ->leftJoin('tipos_pago as tp', 'tp.id', '=', 'p.id_metodo')
            ->leftJoin('customers as c', 'c.id', '=', 'v.id_cliente')
            ->where('p.fecha', '>=', $filtros['desde'] . ' 00:00:00')
            ->where('p.fecha', '<', \Illuminate\Support\Carbon::parse($filtros['hasta'])
                ->addDay()
                ->startOfDay()
                ->toDateTimeString())
            ->select('p.id as pago_id', 'v.folio_venta')
            ->selectRaw('p.id_metodo as tipo_pago_id')
            ->selectRaw("COALESCE(tp.descripcion, 'Sin tipo de pago') as tipo_pago")
            ->selectRaw('DATE(p.fecha) as fecha')
            ->selectRaw("COALESCE(NULLIF(c.nombre_comercial, ''), c.razon_social, 'Cliente sin nombre') as cliente")
            ->selectRaw($baseGravable . ' as subtotal')
            ->selectRaw('ROUND(COALESCE(p.monto_aplicado, 0) - (' . $baseGravable . '), 2) as iva')
            ->selectRaw('COALESCE(p.monto_aplicado, 0) as total_pago')
            ->selectRaw('p.notes as notas');

        if (isset($filtros['folio_venta'])) {
            $consulta->where('v.folio_venta', $filtros['folio_venta']);
        }
        if (isset($filtros['cliente_id'])) {
            $consulta->where('v.id_cliente', $filtros['cliente_id']);
        }
        if (isset($filtros['nombre_cliente'])) {
            $coincidencia = '%' . $filtros['nombre_cliente'] . '%';
            $consulta->where(function (Builder $query) use ($coincidencia): void {
                $query->where('c.nombre_comercial', 'like', $coincidencia)
                    ->orWhere('c.razon_social', 'like', $coincidencia);
            });
        }
        if (isset($filtros['tipo_pago_id'])) {
            $consulta->where('p.id_metodo', $filtros['tipo_pago_id']);
        }
        if (isset($filtros['vendedor_id'])) {
            $consulta->where('v.id_vendedor', $filtros['vendedor_id']);
        }
        if (isset($filtros['sucursal_id'])) {
            $consulta->where('v.id_sucursal', $filtros['sucursal_id']);
        }

        return $consulta;
    }

    private function textoFiltros(array $filtros): string
    {
        return collect([
            'Folio: ' . ($filtros['folio_venta'] ?? ''),
            'Cliente: ' . ($filtros['cliente'] ?? $filtros['nombre_cliente'] ?? ''),
            'Tipo de pago: ' . ($filtros['tipo_pago'] ?? ''),
            'Vendedor: ' . ($filtros['vendedor'] ?? ''),
            'Sucursal: ' . ($filtros['sucursal'] ?? ''),
        ])->filter(static fn (string $valor): bool => ! str_ends_with($valor, ': '))
            ->implode(' | ');
    }

    private function logoDataUri(?string $logo): ?string
    {
        if ($logo === null || trim($logo) === '') {
            return null;
        }

        if (preg_match('#^data:image/(png|jpe?g|gif|webp);base64,#i', $logo) === 1) {
            return $logo;
        }

        $path = $this->logoPath($logo);
        if ($path === null) {
            return null;
        }

        $mime = mime_content_type($path) ?: 'image/png';

        return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
    }

    private function logoPath(?string $logo): ?string
    {
        if ($logo === null || trim($logo) === '' || preg_match('~^(https?:)?//~i', $logo) === 1) {
            return null;
        }

        $relative = ltrim(str_replace('\\', '/', trim($logo)), '/');
        $relative = preg_replace('#^(storage/|public/)#', '', $relative);
        if (str_contains($relative, '..') || ! Storage::disk('public')->exists($relative)) {
            return null;
        }

        $path = Storage::disk('public')->path($relative);

        return is_file($path) ? $path : null;
    }
}
