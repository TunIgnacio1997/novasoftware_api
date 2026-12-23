<?php

namespace App\Reportes\Contracts;

use Illuminate\Support\Collection;

interface Reporte
{
    public function titulo(): string;

    public function columnas(): array;

    public function filas(array $filtros): Collection;

    public function totales(Collection $filas): array;
}
