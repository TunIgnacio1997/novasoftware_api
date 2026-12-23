<?php

namespace App\Repositories;

use App\DTO\EstadoCuentaClientesFiltros;
use App\Repositories\Contracts\EstadoCuentaClientesRepositoryInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentEstadoCuentaClientesRepository implements EstadoCuentaClientesRepositoryInterface
{
    public function obtener(EstadoCuentaClientesFiltros $filtros): Collection
    {
        return DB::table('customers')
            ->where('customers.id_company', $filtros->companyId)
            ->whereExists(function (Builder $query) use ($filtros): void {
                $query->selectRaw('1')
                    ->from('movimientos_cuentas_clientes as m')
                    ->join('tipos_pago as tp', 'tp.id', '=', 'm.tipo_pago')
                    ->whereColumn('m.id_cliente', 'customers.id')
                    ->when(
                        $filtros->desde !== null,
                        fn (Builder $query) => $query->where('m.fecha', '>=', $filtros->desde . ' 00:00:00')
                    )
                    ->when(
                        $filtros->hasta !== null,
                        fn (Builder $query) => $query->where('m.fecha', '<', \Illuminate\Support\Carbon::parse($filtros->hasta)
                            ->addDay()
                            ->startOfDay()
                            ->toDateTimeString())
                    );
            })
            ->when(
                $filtros->clave !== null,
                fn (Builder $query) => $this->agregarFiltroLike($query, 'customers.num_cliente', $filtros->clave)
            )
            ->when(
                $filtros->razonSocial !== null,
                fn (Builder $query) => $this->agregarFiltroLike($query, 'customers.razon_social', $filtros->razonSocial)
            )
            ->when(
                $filtros->telefono !== null,
                fn (Builder $query) => $this->agregarFiltroLike($query, 'customers.telef1', $filtros->telefono)
            )
            ->orderBy('customers.razon_social')
            ->get([
                'customers.id',
                'customers.num_cliente',
                'customers.razon_social',
                'customers.nombre_comercial',
                'customers.telef1 as telefono',
                'customers.calle',
                'customers.num_ext',
                'customers.cruzamiento',
                'customers.colonia',
                'customers.ciudad',
                'customers.municipio',
                'customers.email',
                'customers.saldo',
            ]);
    }

    private function agregarFiltroLike(Builder $query, string $columna, string $valor): void
    {
        $valorEscapado = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $valor);

        $query->whereRaw($columna . " LIKE ? ESCAPE '!'", ['%' . $valorEscapado . '%']);
    }
}
