<?php

namespace App\Services;

use App\DTO\EstadoCuentaClientesFiltros;
use App\Repositories\Contracts\EstadoCuentaClientesRepositoryInterface;
use Illuminate\Support\Collection;

class ObtenerEstadoCuentaClientes
{
    public function __construct(
        private readonly EstadoCuentaClientesRepositoryInterface $repository
    ) {}

    public function ejecutar(EstadoCuentaClientesFiltros $filtros): array
    {
        $items = $this->repository->obtener($filtros)
            ->map(static function (object $cliente): array {
                $cliente->direccion = self::direccion($cliente);
                $cliente->saldo = round((float) $cliente->saldo, 2);

                return (array) $cliente;
            });

        return [
            'items' => $items,
            'totales' => [
                'clientes' => $items->count(),
                'saldo' => round((float) $items->sum('saldo'), 2),
            ],
        ];
    }

    private static function direccion(object $cliente): ?string
    {
        $partesCalle = [];
        foreach ([
            'calle' => 'C-',
            'num_ext' => '#',
            'cruzamiento' => 'X ',
            'colonia' => 'COL. ',
        ] as $campo => $prefijo) {
            $valor = trim((string) ($cliente->{$campo} ?? ''));
            if ($valor !== '') {
                $partesCalle[] = $prefijo . $valor;
            }
        }

        $ubicacion = array_values(array_filter(
            array_map(
                static fn (string $campo): string => trim((string) ($cliente->{$campo} ?? '')),
                ['ciudad', 'municipio']
            ),
            static fn (string $valor): bool => $valor !== ''
        ));
        $direccion = implode(' ', $partesCalle);
        $geografia = implode(', ', $ubicacion);

        if ($direccion !== '' && $geografia !== '') {
            return $direccion . ', ' . $geografia;
        }

        return $direccion !== '' ? $direccion : ($geografia !== '' ? $geografia : null);
    }
}
