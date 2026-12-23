<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }}</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 8px;
            color: #222;
        }

        h1 {
            margin-bottom: 8px;
            font-size: 16px;
            text-align: center;
        }

        .meta {
            margin-bottom: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            border: 1px solid #999;
            padding: 4px;
        }

        th {
            background-color: #eee;
        }

        td.numeric,
        th.numeric {
            text-align: right;
        }

        tfoot {
            font-weight: bold;
            background-color: #eee;
        }
    </style>
</head>
<body>
    <h1>{{ $titulo }}</h1>

    <div class="meta">
        <div>Periodo: {{ $desde }} a {{ $hasta }}</div>
        <div>Agrupar: {{ $filtros['agrupar'] }}</div>
        <div>Sucursal: {{ $filtros['sucursal'] ?? 'Todas' }}</div>
        <div>Vendedor: {{ $filtros['vendedor'] ?? 'Todos' }}</div>
        <div>Generado en: {{ $generadoEn }} | Usuario: {{ $usuario }}</div>
    </div>

    @if ($filas->isEmpty())
        <p>Sin resultados para los filtros seleccionados</p>
    @endif

    <table>
        <thead>
            <tr>
                @foreach ($columnas as $columna)
                    <th class="{{ $columna['align'] === 'end' ? 'numeric' : '' }}">
                        {{ $columna['title'] }}
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($filas as $fila)
                <tr>
                    @foreach ($columnas as $columna)
                        <td class="{{ $columna['align'] === 'end' ? 'numeric' : '' }}">
                            @if (in_array($columna['key'], [
                                'subtotal', 'descuentos', 'impuestos', 'total',
                                'ticket_promedio', 'devoluciones', 'notas_credito', 'ventas_netas',
                            ], true))
                                ${{ $fila[$columna['key']] }}
                            @else
                                {{ $fila[$columna['key']] ?? '' }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                @foreach ($columnas as $columna)
                    <td class="{{ $columna['align'] === 'end' ? 'numeric' : '' }}">
                        @if ($columna['key'] === 'periodo')
                            Totales
                        @elseif (in_array($columna['key'], [
                            'subtotal', 'descuentos', 'impuestos', 'total',
                            'ticket_promedio', 'devoluciones', 'notas_credito', 'ventas_netas',
                        ], true))
                            ${{ $totales[$columna['key']] }}
                        @else
                            {{ $totales[$columna['key']] ?? '' }}
                        @endif
                    </td>
                @endforeach
            </tr>
        </tfoot>
    </table>
</body>
</html>
