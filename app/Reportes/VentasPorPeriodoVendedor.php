<?php

namespace App\Reportes;

use App\Reportes\Contracts\Reporte;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class VentasPorPeriodoVendedor implements Reporte
{
    private array $totales = [];

    private const CAMPOS_MONETARIOS = [
        'subtotal',
        'descuentos',
        'impuestos',
        'total',
        'ticket_promedio',
        'devoluciones',
        'notas_credito',
        'ventas_netas',
    ];

    public function titulo(): string
    {
        return 'Ventas por periodo y vendedor';
    }

    public function columnas(): array
    {
        return [
            ['key' => 'periodo', 'title' => 'Periodo', 'align' => 'start'],
            ['key' => 'vendedor', 'title' => 'Vendedor', 'align' => 'start'],
            ['key' => 'num_ventas', 'title' => 'Ventas', 'align' => 'end'],
            ['key' => 'subtotal', 'title' => 'Subtotal', 'align' => 'end'],
            ['key' => 'descuentos', 'title' => 'Descuentos', 'align' => 'end'],
            ['key' => 'impuestos', 'title' => 'Impuestos', 'align' => 'end'],
            ['key' => 'total', 'title' => 'Total', 'align' => 'end'],
            ['key' => 'ticket_promedio', 'title' => 'Ticket promedio', 'align' => 'end'],
            ['key' => 'devoluciones', 'title' => 'Devoluciones', 'align' => 'end'],
            ['key' => 'notas_credito', 'title' => 'Notas de crédito', 'align' => 'end'],
            ['key' => 'ventas_netas', 'title' => 'Ventas netas', 'align' => 'end'],
        ];
    }

    public function reglas(): array
    {
        return [];
    }

    public function filas(array $filtros): Collection
    {
        $fuentes = $this->ventasAgrupadas($filtros)
            ->unionAll($this->devolucionesSinVenta($filtros))
            ->unionAll($this->notasSinVenta($filtros));

        if (isset($filtros['vendedor_id'])) {
            $vendedorQuery = DB::table('vendedores')->where('id', $filtros['vendedor_id']);
            if (isset($filtros['sucursal_id'])) {
                $vendedorQuery->where('id_sucursal', $filtros['sucursal_id']);
            }
            $vendedor = $vendedorQuery->first(['id', 'nombre']);

            if ($vendedor !== null) {
                foreach ($this->periodosEnRango($filtros) as $periodo) {
                    $fuentes->unionAll(DB::query()->selectRaw(
                        '? as periodo_key, ? as vendedor_id, ? as vendedor, 0 as num_ventas,'
                        . ' 0 as subtotal, 0 as descuentos, 0 as impuestos, 0 as total,'
                        . ' 0 as devoluciones, 0 as notas_credito',
                        [$periodo, $vendedor->id, $vendedor->nombre]
                    ));
                }
            }
        }

        $agrupadas = DB::query()
            ->fromSub($fuentes, 'fuentes')
            ->select('periodo_key', 'vendedor_id')
            ->selectRaw('MAX(vendedor) as vendedor')
            ->selectRaw('SUM(num_ventas) as num_ventas')
            ->selectRaw('ROUND(SUM(subtotal), 2) as subtotal')
            ->selectRaw('ROUND(SUM(descuentos), 2) as descuentos')
            ->selectRaw('ROUND(SUM(impuestos), 2) as impuestos')
            ->selectRaw('ROUND(SUM(total), 2) as total')
            ->selectRaw('ROUND(SUM(devoluciones), 2) as devoluciones')
            ->selectRaw('ROUND(SUM(notas_credito), 2) as notas_credito')
            ->selectRaw(
                'ROUND(SUM(total) - SUM(devoluciones) - SUM(notas_credito), 2) as ventas_netas'
            )
            ->selectRaw(
                'CASE WHEN SUM(num_ventas) = 0 THEN 0'
                . ' ELSE ROUND(SUM(total) / SUM(num_ventas), 2) END as ticket_promedio'
            )
            ->groupBy('periodo_key', 'vendedor_id')
            ->orderBy('periodo_key')
            ->orderByDesc('ventas_netas');

        $resultados = $agrupadas->get();
        $this->totales = $this->consultarTotales($fuentes);

        return $resultados->map(function (object $fila): array {
            $datos = [
                'periodo' => $this->etiquetaPeriodo((string) $fila->periodo_key),
                'vendedor' => $fila->vendedor,
                'num_ventas' => (int) $fila->num_ventas,
            ];

            foreach (self::CAMPOS_MONETARIOS as $campo) {
                $datos[$campo] = $this->decimal((string) $fila->{$campo});
            }

            return $datos;
        });
    }

    public function totales(Collection $filas): array
    {
        return $this->totales;
    }

    private function ventasAgrupadas(array $filtros): Builder
    {
        $detalles = DB::table('detalle_venta')
            ->select('id_venta')
            ->selectRaw('SUM(cantidad * precio_unitario) as subtotal')
            ->groupBy('id_venta');

        $preciosVenta = DB::table('detalle_venta')
            ->select('id_venta', 'id_producto')
            ->selectRaw(
                'SUM(cantidad * precio_unitario) / NULLIF(SUM(cantidad), 0) as precio_unitario'
            )
            ->groupBy('id_venta', 'id_producto');

        $devoluciones = DB::table('devoluciones as d')
            ->join('detalle_devolucion as dd', 'dd.id_devolucion', '=', 'd.id')
            ->leftJoinSub($preciosVenta, 'pv', function ($join) {
                $join->on('pv.id_venta', '=', 'd.id_orden')
                    ->on('pv.id_producto', '=', 'dd.id_producto');
            })
            ->where('d.tipo', 2)
            ->where('d.estatus', 1)
            ->select('d.id_orden as id_venta')
            ->selectRaw(
                'SUM(dd.cantidad_devuelta * COALESCE(dd.precio, pv.precio_unitario, 0)) as monto'
            )
            ->groupBy('d.id_orden');

        $notas = DB::table('movimientos_cuentas_clientes')
            ->where('nota_credito', true)
            ->where('estatus', 'A')
            ->where('id_venta', '>', 0)
            ->select('id_venta')
            ->selectRaw('SUM(abono) as monto')
            ->groupBy('id_venta');

        $periodo = $this->expresionPeriodo('v.fecha_registro', $filtros['agrupar']);
        $subtotal = 'COALESCE(detalle.subtotal, v.importe + COALESCE(v.descuento, 0))';
        $impuestos = 'v.importe - (' . $subtotal . ') + COALESCE(v.descuento, 0)';

        $query = DB::table('ventas as v')
            ->leftJoin('vendedores as vend', 'vend.id', '=', 'v.id_vendedor')
            ->leftJoinSub($detalles, 'detalle', 'detalle.id_venta', '=', 'v.id_venta')
            ->leftJoinSub($devoluciones, 'devoluciones', 'devoluciones.id_venta', '=', 'v.id_venta')
            ->leftJoinSub($notas, 'notas', 'notas.id_venta', '=', 'v.id_venta')
            ->where('v.fecha_registro', '>=', $filtros['desde'] . ' 00:00:00')
            ->where('v.fecha_registro', '<=', $filtros['hasta'] . ' 23:59:59.999999')
            ->where('v.id_estatus', '<>', 0)
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('estatus as excluido')
                    ->whereColumn('excluido.id', 'v.id_estatus')
                    ->where(function ($query) {
                        foreach (['%cancel%', '%anul%', '%cotiz%'] as $patron) {
                            $query->orWhereRaw(
                                "LOWER(COALESCE(excluido.descripcion, '')) LIKE ?"
                                . " OR LOWER(COALESCE(excluido.tipo, '')) LIKE ?",
                                [$patron, $patron]
                            );
                        }
                    });
            });

        $this->aplicarFiltrosVenta($query, $filtros, 'v.id_sucursal', 'vend.id');

        return $query
            ->selectRaw($periodo . ' as periodo_key')
            ->selectRaw('COALESCE(vend.id, 0) as vendedor_id')
            ->selectRaw("COALESCE(vend.nombre, 'Sin vendedor') as vendedor")
            ->selectRaw('COUNT(*) as num_ventas')
            ->selectRaw('SUM(' . $subtotal . ') as subtotal')
            ->selectRaw('SUM(COALESCE(v.descuento, 0)) as descuentos')
            ->selectRaw('SUM(' . $impuestos . ') as impuestos')
            ->selectRaw('SUM(v.importe) as total')
            ->selectRaw('SUM(COALESCE(devoluciones.monto, 0)) as devoluciones')
            ->selectRaw('SUM(COALESCE(notas.monto, 0)) as notas_credito')
            ->groupByRaw($periodo)
            ->groupBy('vend.id', 'vend.nombre');
    }

    private function devolucionesSinVenta(array $filtros): Builder
    {
        $preciosVenta = DB::table('detalle_venta')
            ->select('id_venta', 'id_producto')
            ->selectRaw(
                'SUM(cantidad * precio_unitario) / NULLIF(SUM(cantidad), 0) as precio_unitario'
            )
            ->groupBy('id_venta', 'id_producto');

        $periodo = $this->expresionPeriodo('d.fecha', $filtros['agrupar']);

        $query = DB::table('devoluciones as d')
            ->join('detalle_devolucion as dd', 'dd.id_devolucion', '=', 'd.id')
            ->join('almacenes as a', 'a.clave', '=', 'd.id_almacen')
            ->leftJoin('vendedores as vend', function ($join) {
                $join->on('vend.id_users', '=', 'd.id_usuario')
                    ->orOn('vend.id_usuario', '=', 'd.id_usuario');
            })
            ->leftJoinSub($preciosVenta, 'pv', function ($join) {
                $join->on('pv.id_venta', '=', 'd.id_orden')
                    ->on('pv.id_producto', '=', 'dd.id_producto');
            })
            ->where('d.tipo', 2)
            ->where('d.estatus', 1)
            ->where('d.fecha', '>=', $filtros['desde'] . ' 00:00:00')
            ->where('d.fecha', '<=', $filtros['hasta'] . ' 23:59:59.999999')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('ventas as relacionada')
                    ->whereColumn('relacionada.id_venta', 'd.id_orden');
            });

        $this->aplicarFiltrosVenta($query, $filtros, 'a.id_sucursal', 'vend.id');

        return $query
            ->selectRaw($periodo . ' as periodo_key')
            ->selectRaw('COALESCE(vend.id, 0) as vendedor_id')
            ->selectRaw("COALESCE(vend.nombre, 'Sin vendedor') as vendedor")
            ->selectRaw('0 as num_ventas, 0 as subtotal, 0 as descuentos, 0 as impuestos, 0 as total')
            ->selectRaw(
                'SUM(dd.cantidad_devuelta * COALESCE(dd.precio, pv.precio_unitario, 0))'
                . ' as devoluciones'
            )
            ->selectRaw('0 as notas_credito')
            ->groupByRaw($periodo)
            ->groupBy('vend.id', 'vend.nombre');
    }

    private function notasSinVenta(array $filtros): Builder
    {
        $periodo = $this->expresionPeriodo('m.fecha', $filtros['agrupar']);

        $query = DB::table('movimientos_cuentas_clientes as m')
            ->leftJoin('vendedores as vend', function ($join) {
                $join->on('vend.id_users', '=', 'm.id_usuario')
                    ->orOn('vend.id_usuario', '=', 'm.id_usuario');
            })
            ->where('m.nota_credito', true)
            ->where('m.estatus', 'A')
            ->where(function ($query) {
                $query->where('m.id_venta', 0)
                    ->orWhereNotExists(function ($query) {
                        $query->selectRaw('1')
                            ->from('ventas as relacionada')
                            ->whereColumn('relacionada.id_venta', 'm.id_venta');
                    });
            })
            ->where('m.fecha', '>=', $filtros['desde'] . ' 00:00:00')
            ->where('m.fecha', '<=', $filtros['hasta'] . ' 23:59:59.999999');

        $this->aplicarFiltrosVenta($query, $filtros, 'm.id_sucursal', 'vend.id');

        return $query
            ->selectRaw($periodo . ' as periodo_key')
            ->selectRaw('COALESCE(vend.id, 0) as vendedor_id')
            ->selectRaw("COALESCE(vend.nombre, 'Sin vendedor') as vendedor")
            ->selectRaw('0 as num_ventas, 0 as subtotal, 0 as descuentos, 0 as impuestos, 0 as total')
            ->selectRaw('0 as devoluciones')
            ->selectRaw('SUM(m.abono) as notas_credito')
            ->groupByRaw($periodo)
            ->groupBy('vend.id', 'vend.nombre');
    }

    private function aplicarFiltrosVenta(
        Builder $query,
        array $filtros,
        string $sucursalColumn,
        string $vendedorColumn
    ): void {
        if (isset($filtros['sucursal_id'])) {
            $query->where($sucursalColumn, $filtros['sucursal_id']);
        }

        if (isset($filtros['vendedor_id'])) {
            $query->where($vendedorColumn, $filtros['vendedor_id']);
        }
    }

    private function consultarTotales(Builder $fuentes): array
    {
        $totales = DB::query()
            ->fromSub(clone $fuentes, 'fuentes')
            ->selectRaw('COALESCE(SUM(num_ventas), 0) as num_ventas')
            ->selectRaw('ROUND(COALESCE(SUM(subtotal), 0), 2) as subtotal')
            ->selectRaw('ROUND(COALESCE(SUM(descuentos), 0), 2) as descuentos')
            ->selectRaw('ROUND(COALESCE(SUM(impuestos), 0), 2) as impuestos')
            ->selectRaw('ROUND(COALESCE(SUM(total), 0), 2) as total')
            ->selectRaw('ROUND(COALESCE(SUM(devoluciones), 0), 2) as devoluciones')
            ->selectRaw('ROUND(COALESCE(SUM(notas_credito), 0), 2) as notas_credito')
            ->selectRaw(
                'ROUND(COALESCE(SUM(total), 0) - COALESCE(SUM(devoluciones), 0)'
                . ' - COALESCE(SUM(notas_credito), 0), 2) as ventas_netas'
            )
            ->selectRaw(
                'CASE WHEN COALESCE(SUM(num_ventas), 0) = 0 THEN 0'
                . ' ELSE ROUND(SUM(total) / SUM(num_ventas), 2) END as ticket_promedio'
            )
            ->first();

        $resultado = ['num_ventas' => (int) $totales->num_ventas];
        foreach (self::CAMPOS_MONETARIOS as $campo) {
            $resultado[$campo] = $this->decimal((string) $totales->{$campo});
        }

        return $resultado;
    }

    private function expresionPeriodo(string $columna, string $agrupar): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $juevesIso = "date({$columna}, '-3 days', 'weekday 4')";

            return match ($agrupar) {
                'dia' => "strftime('%Y-%m-%d', {$columna})",
                'semana' => "strftime('%Y', {$juevesIso}) || printf('%02d',"
                    . " CAST((CAST(strftime('%j', {$juevesIso}) AS INTEGER) - 1) / 7 AS INTEGER) + 1)",
                'mes' => "strftime('%Y-%m', {$columna})",
            };
        }

        return match ($agrupar) {
            'dia' => "DATE_FORMAT({$columna}, '%Y-%m-%d')",
            'semana' => "YEARWEEK({$columna}, 3)",
            'mes' => "DATE_FORMAT({$columna}, '%Y-%m')",
        };
    }

    private function periodosEnRango(array $filtros): array
    {
        $desde = Carbon::parse($filtros['desde'])->startOfDay();
        $hasta = Carbon::parse($filtros['hasta'])->startOfDay();
        $periodos = [];

        if ($filtros['agrupar'] === 'dia') {
            for ($fecha = $desde->copy(); $fecha->lte($hasta); $fecha->addDay()) {
                $periodos[] = $fecha->toDateString();
            }

            return $periodos;
        }

        if ($filtros['agrupar'] === 'semana') {
            for (
                $fecha = $desde->copy()->startOfWeek(Carbon::MONDAY);
                $fecha->lte($hasta);
                $fecha->addWeek()
            ) {
                $periodos[] = $fecha->isoWeekYear . str_pad((string) $fecha->isoWeek, 2, '0', STR_PAD_LEFT);
            }

            return $periodos;
        }

        for ($fecha = $desde->copy()->startOfMonth(); $fecha->lte($hasta); $fecha->addMonth()) {
            $periodos[] = $fecha->format('Y-m');
        }

        return $periodos;
    }

    private function etiquetaPeriodo(string $periodo): string
    {
        if (preg_match('/^\d{6}$/', $periodo)) {
            $year = (int) substr($periodo, 0, 4);
            $week = (int) substr($periodo, 4, 2);
            $inicio = Carbon::now()->setISODate($year, $week)->startOfWeek(Carbon::MONDAY);

            return sprintf(
                'Semana %d (%s a %s)',
                $week,
                $inicio->toDateString(),
                $inicio->copy()->addDays(6)->toDateString()
            );
        }

        if (preg_match('/^\d{4}-\d{2}$/', $periodo)) {
            $mes = Carbon::createFromFormat('Y-m', $periodo)
                ->locale('es')
                ->translatedFormat('F Y');

            return mb_strtoupper(mb_substr($mes, 0, 1, 'UTF-8'), 'UTF-8')
                . mb_substr($mes, 1, null, 'UTF-8');
        }

        return $periodo;
    }

    private function decimal(string $monto): string
    {
        if (! preg_match('/^-?\d+(?:\.\d+)?$/', $monto)) {
            throw new \UnexpectedValueException('La base de datos devolvió un monto no decimal.');
        }

        $negativo = str_starts_with($monto, '-');
        $monto = ltrim($monto, '-');
        [$entero, $fraccion] = array_pad(explode('.', $monto, 2), 2, '');
        $fraccion = str_pad($fraccion, 2, '0');

        return ($negativo ? '-' : '') . $entero . '.' . substr($fraccion, 0, 2);
    }
}
