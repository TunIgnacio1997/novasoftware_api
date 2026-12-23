<?php

namespace App\Exports;

use App\Reportes\Contracts\Reporte;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Events\BeforeSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ReporteExport implements FromCollection, WithHeadings, WithTitle, ShouldAutoSize, WithStyles, WithColumnFormatting, WithCustomStartCell, WithEvents, WithDrawings
{
    private const CAMPOS_MONETARIOS = [
        'subtotal',
        'descuentos',
        'impuestos',
        'total',
        'ticket_promedio',
        'devoluciones',
        'notas_credito',
        'ventas_netas',
        'saldo',
    ];

    public function __construct(
        private readonly Reporte $reporte,
        private readonly Collection $filas,
        private readonly array $totales,
        private readonly ?array $filaTotales = null,
        private readonly ?array $encabezado = null
    ) {}

    public function collection(): Collection
    {
        $columnas = $this->reporte->columnas();
        $filas = $this->filas;

        if ($filas->isEmpty()) {
            $vacia = array_fill_keys(array_column($columnas, 'key'), '');
            $campoEtiqueta = array_key_exists('folio_venta', $vacia)
                ? 'folio_venta'
                : (array_key_exists('periodo', $vacia) ? 'periodo' : array_key_first($vacia));
            if ($campoEtiqueta !== null) {
                $vacia[$campoEtiqueta] = 'Sin resultados para los filtros seleccionados';
            }
            $filas->push($vacia);
        }

        $filaTotales = $this->filaTotales;
        if ($filaTotales === null) {
            $filaTotales = [];
            foreach ($columnas as $columna) {
                $key = $columna['key'];
                $filaTotales[$key] = match ($key) {
                    'periodo' => 'Totales',
                    'vendedor' => '',
                    default => $this->totales[$key] ?? '',
                };
            }
        }

        $filas->push($filaTotales);

        return $filas->map(fn (array $fila) => array_values(array_map(
            static fn (array $columna) => $fila[$columna['key']] ?? '',
            $columnas
        )));
    }

    public function headings(): array
    {
        return array_column($this->reporte->columnas(), 'title');
    }

    public function title(): string
    {
        $titulo = preg_replace('/[\\\\\/\?\*\[\]:]/', '', $this->reporte->titulo());

        return mb_substr($titulo, 0, 31);
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = $sheet->getHighestRow();
        $headerRow = $this->encabezado === null ? 1 : 7;

        return [
            $headerRow => ['font' => ['bold' => true]],
            $lastRow => ['font' => ['bold' => true]],
        ];
    }

    public function columnFormats(): array
    {
        $formats = [];

        foreach ($this->reporte->columnas() as $index => $columna) {
            if (in_array($columna['key'], self::CAMPOS_MONETARIOS, true)) {
                $formats[Coordinate::stringFromColumnIndex($index + 1)] =
                    '"$"#,##0.00;[Red]-"$"#,##0.00';
            }
            if (in_array($columna['key'], ['iva', 'total_pago'], true)) {
                $formats[Coordinate::stringFromColumnIndex($index + 1)] =
                    '"$"#,##0.00;[Red]-"$"#,##0.00';
            }
        }

        return $formats;
    }

    public function startCell(): string
    {
        return $this->encabezado === null ? 'A1' : 'A7';
    }

    public function drawings(): array
    {
        $logo = $this->encabezado['logo_path'] ?? null;
        if (! is_string($logo) || ! is_file($logo)) {
            return [];
        }

        $drawing = new Drawing();
        $drawing->setName('Logo');
        $drawing->setDescription('Logo de empresa o sucursal');
        $drawing->setPath($logo);
        $drawing->setHeight(60);
        $drawing->setCoordinates('A1');

        return [$drawing];
    }

    public function registerEvents(): array
    {
        return [
            BeforeSheet::class => function (BeforeSheet $event): void {
                if ($this->encabezado === null) {
                    return;
                }

                $sheet = $event->sheet->getDelegate();
                $ultimaColumna = Coordinate::stringFromColumnIndex(count($this->reporte->columnas()));
                $ultimaColumnaTexto = strcmp($ultimaColumna, 'B') < 0 ? 'B' : $ultimaColumna;

                foreach ([
                    1 => $this->encabezado['nombre'] ?? '',
                    2 => $this->encabezado['direccion'] ?? '',
                    3 => $this->encabezado['telefonos'] ?? '',
                    4 => $this->encabezado['titulo'] ?? $this->reporte->titulo(),
                    5 => trim(($this->encabezado['desde'] ?? '') . ' a ' . ($this->encabezado['hasta'] ?? '')),
                    6 => $this->encabezado['filtros'] ?? '',
                ] as $fila => $valor) {
                    $sheet->mergeCells('B' . $fila . ':' . $ultimaColumnaTexto . $fila);
                    $sheet->setCellValue('B' . $fila, $valor);
                }

                $sheet->getStyle('B1:B1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('B4:B4')->getFont()->setBold(true)->setSize(12);
            },
            AfterSheet::class => function (AfterSheet $event): void {
                if ($this->encabezado === null) {
                    return;
                }

                $sheet = $event->sheet->getDelegate();
                $inicio = 8;
                $fin = $sheet->getHighestRow();
                for ($fila = $inicio; $fila <= $fin; $fila++) {
                    if ($sheet->getCell('A' . $fila)->getValue() === 'Subtotal') {
                        $sheet->getStyle('A' . $fila . ':' . $sheet->getHighestColumn() . $fila)
                            ->getFont()
                            ->setBold(true);
                    }
                }
            },
        ];
    }
}
