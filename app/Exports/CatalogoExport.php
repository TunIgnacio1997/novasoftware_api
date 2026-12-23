<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class CatalogoExport implements FromCollection, WithHeadings
{
    /**
     * @param  class-string<Model>  $modelo
     * @param  array<int, string>  $columnas
     * @param  array<int, string>  $encabezados
     */
    public function __construct(
        private readonly string $modelo,
        private readonly array $columnas,
        private readonly array $encabezados
    ) {}

    public function collection(): Collection
    {
        $modelo = $this->modelo;

        return $modelo::query()->get($this->columnas);
    }

    public function headings(): array
    {
        return $this->encabezados;
    }
}
