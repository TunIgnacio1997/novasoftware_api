<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #222; }
        h1 { font-size: 16px; text-align: center; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #999; padding: 4px; }
        th, tfoot { background-color: #eee; }
        .numeric { text-align: right; }
    </style>
</head>
<body>
    <h1>{{ $titulo }}</h1>
    @if ($filas->isEmpty())
        <p>Sin resultados para los filtros seleccionados</p>
    @endif
    <table>
        <thead>
            <tr>
                @foreach ($columnas as $columna)
                    <th class="{{ $columna['align'] === 'end' ? 'numeric' : '' }}">{{ $columna['title'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($filas as $fila)
                <tr>
                    @foreach ($columnas as $columna)
                        <td class="{{ $columna['align'] === 'end' ? 'numeric' : '' }}">
                            {{ $fila[$columna['key']] ?? '' }}
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                @foreach ($columnas as $columna)
                    <td class="{{ $columna['align'] === 'end' ? 'numeric' : '' }}">
                        @if ($columna['key'] === 'num_cliente')
                            Totales ({{ $totales['clientes'] }} clientes)
                        @elseif ($columna['key'] === 'saldo')
                            {{ number_format($totales['saldo'], 2, '.', '') }}
                        @endif
                    </td>
                @endforeach
            </tr>
        </tfoot>
    </table>
</body>
</html>
