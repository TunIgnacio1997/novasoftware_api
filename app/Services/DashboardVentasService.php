<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardVentasService
{
    private const MESES = [
        1 => 'Enero',
        2 => 'Febrero',
        3 => 'Marzo',
        4 => 'Abril',
        5 => 'Mayo',
        6 => 'Junio',
        7 => 'Julio',
        8 => 'Agosto',
        9 => 'Septiembre',
        10 => 'Octubre',
        11 => 'Noviembre',
        12 => 'Diciembre',
    ];

    public function obtener(array $filtros): array
    {
        $cacheKey = 'dashboard:ventas:' . hash(
            'sha256',
            json_encode($filtros, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)
        );

        return Cache::remember(
            $cacheKey,
            now()->addMinutes(5),
            fn (): array => $this->construirRespuesta($filtros)
        );
    }

    private function construirRespuesta(array $filtros): array
    {
        $desde = Carbon::parse($filtros['desde'])->startOfDay();
        $hasta = Carbon::parse($filtros['hasta'])->startOfDay();
        $diasPeriodo = $desde->diffInDays($hasta) + 1;
        $periodoAnteriorHasta = $desde->copy()->subDay();
        $periodoAnteriorDesde = $periodoAnteriorHasta->copy()->subDays($diasPeriodo - 1);

        $ventasActuales = $this->totalesVentas($filtros, $desde, $hasta);
        $ventasAnteriores = $this->totalesVentas(
            $filtros,
            $periodoAnteriorDesde,
            $periodoAnteriorHasta
        );
        $devoluciones = $this->totalDevoluciones($filtros, $desde, $hasta);
        $notasCredito = $this->totalNotasCredito($filtros, $desde, $hasta);

        $totalActual = (float) $ventasActuales->ventas_totales;
        $totalAnterior = (float) $ventasAnteriores->ventas_totales;
        $numeroVentas = (int) $ventasActuales->numero_ventas;

        return [
            'kpis' => [
                'ventas_totales' => round($totalActual, 2),
                'numero_ventas' => $numeroVentas,
                'ticket_promedio' => $numeroVentas > 0
                    ? round($totalActual / $numeroVentas, 2)
                    : 0,
                'ventas_netas' => round(
                    $totalActual - $devoluciones - $notasCredito,
                    2
                ),
                'variacion_porcentaje' => $totalAnterior > 0
                    ? round((($totalActual - $totalAnterior) / $totalAnterior) * 100, 2)
                    : 0,
            ],
            'por_familia' => $this->ventasPorFamilia($filtros, $desde, $hasta),
            'semanal_vendedor' => $this->ventasSemanalesPorVendedor($filtros, $hasta),
            'mejores_meses' => $this->ventasPorMes($filtros, $hasta),
            'mejores_clientes' => $this->mejoresClientes($filtros, $hasta),
        ];
    }

    private function totalesVentas(array $filtros, Carbon $desde, Carbon $hasta): object
    {
        return $this->ventasQuery($filtros, $desde, $hasta)
            ->selectRaw('COALESCE(SUM(v.importe), 0) as ventas_totales')
            ->selectRaw('COUNT(*) as numero_ventas')
            ->first();
    }

    private function ventasPorFamilia(array $filtros, Carbon $desde, Carbon $hasta): array
    {
        $familia = "COALESCE(NULLIF(f.nombre, ''), NULLIF(p.familia, ''), 'Sin familia')";
        $grupos = $this->ventasQuery($filtros, $desde, $hasta)
            ->join('detalle_venta as dv', 'dv.id_venta', '=', 'v.id_venta')
            ->leftJoin('productos as p', 'p.id', '=', 'dv.id_producto')
            ->leftJoin('familias as f', 'f.id', '=', 'p.id_familia')
            ->selectRaw($familia . ' as familia')
            ->selectRaw('SUM(dv.cantidad * dv.precio_unitario) as ventas')
            ->groupByRaw($familia);

        $top = (clone $grupos)
            ->orderByDesc('ventas')
            ->limit(8)
            ->get();

        $salida = $top->map(static fn (object $fila): array => [
            'familia' => $fila->familia,
            'ventas' => round((float) $fila->ventas, 2),
        ])->all();

        if ($top->isNotEmpty()) {
            $otras = DB::query()
                ->fromSub(clone $grupos, 'familias_agrupadas')
                ->whereNotIn('familia', $top->pluck('familia')->all())
                ->sum('ventas');

            if ((float) $otras !== 0.0) {
                $salida[] = [
                    'familia' => 'Otras',
                    'ventas' => round((float) $otras, 2),
                ];
            }
        }

        return $salida;
    }

    private function ventasSemanalesPorVendedor(array $filtros, Carbon $hasta): array
    {
        $desde = $hasta->copy()->subDays(6);
        $fechas = [];

        for ($fecha = $desde->copy(); $fecha->lte($hasta); $fecha->addDay()) {
            $fechas[] = $fecha->toDateString();
        }

        $porDia = $this->ventasQuery($filtros, $desde, $hasta)
            ->leftJoin('vendedores as vend', 'vend.id', '=', 'v.id_vendedor')
            ->selectRaw('COALESCE(vend.id, 0) as vendedor_id')
            ->selectRaw("COALESCE(vend.nombre, 'Sin vendedor') as vendedor")
            ->selectRaw('DATE(v.fecha_registro) as fecha')
            ->selectRaw('SUM(v.importe) as ventas')
            ->groupByRaw('COALESCE(vend.id, 0)')
            ->groupByRaw("COALESCE(vend.nombre, 'Sin vendedor')")
            ->groupByRaw('DATE(v.fecha_registro)')
            ->get();

        $totales = $this->ventasQuery($filtros, $desde, $hasta)
            ->leftJoin('vendedores as vend', 'vend.id', '=', 'v.id_vendedor')
            ->selectRaw('COALESCE(vend.id, 0) as vendedor_id')
            ->selectRaw("COALESCE(vend.nombre, 'Sin vendedor') as vendedor")
            ->selectRaw('SUM(v.importe) as ventas')
            ->groupByRaw('COALESCE(vend.id, 0)')
            ->groupByRaw("COALESCE(vend.nombre, 'Sin vendedor')")
            ->get();

        $series = [];
        foreach ($totales as $fila) {
            $id = (int) $fila->vendedor_id;
            $series[$id] = [
                'vendedor_id' => $id,
                'vendedor' => $fila->vendedor,
                'dias' => array_map(
                    static fn (string $fecha): array => ['fecha' => $fecha, 'ventas' => 0],
                    $fechas
                ),
                'total' => round((float) $fila->ventas, 2),
            ];
        }

        $indicesFecha = array_flip($fechas);
        foreach ($porDia as $fila) {
            $id = (int) $fila->vendedor_id;
            $indice = $indicesFecha[$fila->fecha] ?? null;

            if ($indice !== null && isset($series[$id])) {
                $series[$id]['dias'][$indice]['ventas'] = round((float) $fila->ventas, 2);
            }
        }

        return array_values($series);
    }

    private function ventasPorMes(array $filtros, Carbon $hasta): array
    {
        $anioActual = (int) $hasta->year;
        $anioAnterior = $anioActual - 1;
        $inicioActual = Carbon::create($anioActual, 1, 1)->startOfDay();
        $inicioAnterior = Carbon::create($anioAnterior, 1, 1)->startOfDay();
        $ultimoDiaMesAnterior = Carbon::create($anioAnterior, $hasta->month, 1)->daysInMonth;
        $hastaAnterior = Carbon::create(
            $anioAnterior,
            $hasta->month,
            min($hasta->day, $ultimoDiaMesAnterior)
        )->startOfDay();

        $actuales = $this->totalesPorMes($filtros, $inicioActual, $hasta);
        $anteriores = $this->totalesPorMes($filtros, $inicioAnterior, $hastaAnterior);

        $meses = [];
        for ($mes = 1; $mes <= 12; $mes++) {
            $meses[] = [
                'mes' => $mes,
                'nombre' => self::MESES[$mes],
                'anio_actual' => $anioActual,
                'ventas_actual' => $actuales[$mes] ?? 0,
                'anio_anterior' => $anioAnterior,
                'ventas_anterior' => $anteriores[$mes] ?? 0,
            ];
        }

        return $meses;
    }

    private function totalesPorMes(array $filtros, Carbon $desde, Carbon $hasta): array
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $anio = "CAST(strftime('%Y', v.fecha_registro) AS INTEGER)";
            $mes = "CAST(strftime('%m', v.fecha_registro) AS INTEGER)";
        } else {
            $anio = 'YEAR(v.fecha_registro)';
            $mes = 'MONTH(v.fecha_registro)';
        }

        $filas = $this->ventasQuery($filtros, $desde, $hasta)
            ->selectRaw($mes . ' as mes')
            ->selectRaw('SUM(v.importe) as ventas')
            ->groupByRaw($anio)
            ->groupByRaw($mes)
            ->get();

        $totales = [];
        foreach ($filas as $fila) {
            $totales[(int) $fila->mes] = round((float) $fila->ventas, 2);
        }

        return $totales;
    }

    private function mejoresClientes(array $filtros, Carbon $hasta): array
    {
        $desde = $hasta->copy()->subMonthsNoOverflow(6)->addDay()->startOfDay();

        return $this->ventasQuery($filtros, $desde, $hasta)
            ->leftJoin('customers as c', 'c.id', '=', 'v.id_cliente')
            ->selectRaw('v.id_cliente as cliente_id')
            ->selectRaw("COALESCE(c.nombre_comercial, c.razon_social, 'Cliente sin nombre') as cliente")
            ->selectRaw('SUM(v.importe) as ventas')
            ->selectRaw('COUNT(*) as numero_ventas')
            ->groupBy('v.id_cliente', 'c.nombre_comercial', 'c.razon_social')
            ->orderByDesc('ventas')
            ->limit(10)
            ->get()
            ->map(static fn (object $fila): array => [
                'cliente_id' => (int) $fila->cliente_id,
                'cliente' => $fila->cliente,
                'ventas' => round((float) $fila->ventas, 2),
                'numero_ventas' => (int) $fila->numero_ventas,
            ])
            ->all();
    }

    private function totalDevoluciones(array $filtros, Carbon $desde, Carbon $hasta): float
    {
        $preciosVenta = DB::table('detalle_venta')
            ->select('id_venta', 'id_producto')
            ->selectRaw(
                'SUM(cantidad * precio_unitario) / NULLIF(SUM(cantidad), 0) as precio_unitario'
            )
            ->groupBy('id_venta', 'id_producto');

        $relacionadas = $this->ventasQuery($filtros, $desde, $hasta)
            ->join('devoluciones as d', 'd.id_orden', '=', 'v.id_venta')
            ->join('detalle_devolucion as dd', 'dd.id_devolucion', '=', 'd.id')
            ->leftJoinSub($preciosVenta, 'pv', function ($join): void {
                $join->on('pv.id_venta', '=', 'd.id_orden')
                    ->on('pv.id_producto', '=', 'dd.id_producto');
            })
            ->where('d.tipo', 2)
            ->where('d.estatus', 1)
            ->selectRaw(
                'COALESCE(SUM(dd.cantidad_devuelta * COALESCE(dd.precio, pv.precio_unitario, 0)), 0) as monto'
            )
            ->value('monto');

        $sinVenta = DB::table('devoluciones as d')
            ->join('detalle_devolucion as dd', 'dd.id_devolucion', '=', 'd.id')
            ->leftJoin('almacenes as a', 'a.clave', '=', 'd.id_almacen')
            ->where('d.tipo', 2)
            ->where('d.estatus', 1)
            ->where('d.fecha', '>=', $this->inicio($desde))
            ->where('d.fecha', '<', $this->finExclusivo($hasta))
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('ventas as venta_relacionada')
                    ->whereColumn('venta_relacionada.id_venta', 'd.id_orden');
            });

        if (isset($filtros['sucursal_id'])) {
            $sinVenta->where('a.id_sucursal', $filtros['sucursal_id']);
        }
        if (isset($filtros['usuario_id'])) {
            $sinVenta->where('d.id_usuario', $filtros['usuario_id']);
        }

        $montoSinVenta = $sinVenta
            ->selectRaw(
                'COALESCE(SUM(dd.cantidad_devuelta * COALESCE(dd.precio, 0)), 0) as monto'
            )
            ->value('monto');

        return (float) $relacionadas + (float) $montoSinVenta;
    }

    private function totalNotasCredito(array $filtros, Carbon $desde, Carbon $hasta): float
    {
        $relacionadas = $this->ventasQuery($filtros, $desde, $hasta)
            ->join('movimientos_cuentas_clientes as m', 'm.id_venta', '=', 'v.id_venta')
            ->where('m.nota_credito', true)
            ->where('m.estatus', 'A')
            ->selectRaw('COALESCE(SUM(m.abono), 0) as monto')
            ->value('monto');

        $sinVenta = DB::table('movimientos_cuentas_clientes as m')
            ->where('m.nota_credito', true)
            ->where('m.estatus', 'A')
            ->where(function (Builder $query): void {
                $query->where('m.id_venta', 0)
                    ->orWhereNotExists(function ($subquery): void {
                        $subquery->selectRaw('1')
                            ->from('ventas as venta_relacionada')
                            ->whereColumn('venta_relacionada.id_venta', 'm.id_venta');
                    });
            })
            ->where('m.fecha', '>=', $this->inicio($desde))
            ->where('m.fecha', '<', $this->finExclusivo($hasta));

        if (isset($filtros['sucursal_id'])) {
            $sinVenta->where('m.id_sucursal', $filtros['sucursal_id']);
        }
        if (isset($filtros['usuario_id'])) {
            $sinVenta->where('m.id_usuario', $filtros['usuario_id']);
        }

        $montoSinVenta = $sinVenta
            ->selectRaw('COALESCE(SUM(m.abono), 0) as monto')
            ->value('monto');

        return (float) $relacionadas + (float) $montoSinVenta;
    }

    private function ventasQuery(array $filtros, Carbon $desde, Carbon $hasta): Builder
    {
        $query = DB::table('ventas as v')
            ->where('v.fecha_registro', '>=', $this->inicio($desde))
            ->where('v.fecha_registro', '<', $this->finExclusivo($hasta))
            ->where('v.id_estatus', '<>', 0)
            ->whereNotExists(function (Builder $estatus): void {
                $estatus->selectRaw('1')
                    ->from('estatus as status_exclusion')
                    ->whereColumn('status_exclusion.id', 'v.id_estatus')
                    ->where(function (Builder $descripcion): void {
                        foreach (['%cancel%', '%anul%', '%cotiz%'] as $patron) {
                            $descripcion->orWhereRaw(
                                "LOWER(COALESCE(status_exclusion.descripcion, '')) LIKE ?",
                                [$patron]
                            )->orWhereRaw(
                                "LOWER(COALESCE(status_exclusion.tipo, '')) LIKE ?",
                                [$patron]
                            );
                        }
                    });
            });

        if (isset($filtros['sucursal_id'])) {
            $query->where('v.id_sucursal', $filtros['sucursal_id']);
        }
        if (isset($filtros['usuario_id'])) {
            $query->where('v.id_usuario', $filtros['usuario_id']);
        }

        return $query;
    }

    private function inicio(Carbon $fecha): string
    {
        return $fecha->copy()->startOfDay()->toDateTimeString();
    }

    private function finExclusivo(Carbon $fecha): string
    {
        return $fecha->copy()->addDay()->startOfDay()->toDateTimeString();
    }
}
