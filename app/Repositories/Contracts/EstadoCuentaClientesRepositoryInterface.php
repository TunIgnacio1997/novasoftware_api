<?php

namespace App\Repositories\Contracts;

use App\DTO\EstadoCuentaClientesFiltros;
use Illuminate\Support\Collection;

interface EstadoCuentaClientesRepositoryInterface
{
    public function obtener(EstadoCuentaClientesFiltros $filtros): Collection;
}
