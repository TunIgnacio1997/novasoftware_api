<?php

namespace App\DTO;

final readonly class EstadoCuentaClientesFiltros
{
    public function __construct(
        public ?string $clave,
        public ?string $razonSocial,
        public ?string $telefono,
        public ?string $desde,
        public ?string $hasta,
        public int $companyId,
    ) {}
}
