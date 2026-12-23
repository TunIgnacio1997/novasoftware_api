<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }}</title>
    <style>
        @page {
            margin: 24px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 8px;
            color: #222;
        }

        .brand {
            width: 100%;
            margin-bottom: 12px;
        }

        .brand td {
            border: 0;
            vertical-align: middle;
        }

        .logo {
            width: 90px;
            max-height: 65px;
            object-fit: contain;
        }

        .brand-name {
            font-size: 16px;
            font-weight: bold;
        }

        .report-title {
            margin: 10px 0;
            font-size: 15px;
            text-align: center;
        }

        .filters {
            margin-bottom: 12px;
        }

        h2 {
            margin: 12px 0 4px;
            font-size: 10px;
        }

        table.data {
            width: 100%;
            margin-bottom: 8px;
            border-collapse: collapse;
        }

        .data th,
        .data td {
            border: 1px solid #999;
            padding: 4px;
        }

        .data th,
        .subtotal,
        .grand-total {
            background: #eee;
            font-weight: bold;
        }

        .numeric {
            text-align: right;
        }

        .summary {
            width: 45%;
            margin: 12px 0 0 auto;
            border-collapse: collapse;
        }

        .summary th,
        .summary td {
            border: 1px solid #999;
            padding: 5px;
            text-align: right;
        }

        .summary th:first-child,
        .summary td:first-child {
            text-align: left;
        }
    </style>
</head>
<body>
    <table class="brand">
        <tr>
            <td style="width: 100px">
                @if (!empty($encabezado['logo_data_uri']))
                    <img class="logo" src="{{ $encabezado['logo_data_uri'] }}" alt="">
                @endif
            </td>
            <td>
                @if (!empty($encabezado['nombre']))
                    <div class="brand-name">{{ $encabezado['nombre'] }}</div>
                @endif
                @if (!empty($encabezado['direccion']))
                    <div>{{ $encabezado['direccion'] }}</div>
                @endif
                @if (!empty($encabezado['telefonos']))
                    <div>{{ $encabezado['telefonos'] }}</div>
                @endif
            </td>
        </tr>
    </table>

    <h1 class="report-title">{{ $titulo }}</h1>
    <div class="filters">
        <div>Periodo: {{ $filtros['desde'] }} a {{ $filtros['hasta'] }}</div>
        @if (!empty($filtros['folio_venta']))
            <div>Folio: {{ $filtros['folio_venta'] }}</div>
        @endif
        @if (!empty($filtros['cliente']))
            <div>Cliente: {{ $filtros['cliente'] }}</div>
        @elseif (!empty($filtros['nombre_cliente']))
            <div>Cliente: {{ $filtros['nombre_cliente'] }}</div>
        @endif
        @if (!empty($filtros['tipo_pago']))
            <div>Tipo de pago: {{ $filtros['tipo_pago'] }}</div>
        @endif
        @if (!empty($filtros['vendedor']))
            <div>Vendedor: {{ $filtros['vendedor'] }}</div>
        @endif
        @if (!empty($filtros['sucursal']))
            <div>Sucursal: {{ $filtros['sucursal'] }}</div>
        @endif
        <div>Generado en: {{ $generadoEn }} | Usuario: {{ $usuario }}</div>
    </div>

    @if ($sinResultados)
        <p>Sin resultados para los filtros seleccionados.</p>
    @endif

    @foreach ($grupos as $grupo)
        <h2>{{ $grupo['tipo_pago'] }}</h2>
        <table class="data">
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
                @forelse ($grupo['filas'] as $fila)
                    <tr>
                        @foreach ($columnas as $columna)
                            <td class="{{ $columna['align'] === 'end' ? 'numeric' : '' }}">
                                @if (in_array($columna['key'], ['subtotal', 'iva', 'total_pago'], true))
                                    ${{ number_format((float) $fila[$columna['key']], 2) }}
                                @else
                                    {{ $fila[$columna['key']] ?? '' }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($columnas) }}">Sin movimientos.</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="subtotal">
                    <td>Subtotal</td>
                    <td colspan="3"></td>
                    <td class="numeric">${{ number_format((float) $grupo['subtotal']['subtotal'], 2) }}</td>
                    <td class="numeric">${{ number_format((float) $grupo['subtotal']['iva'], 2) }}</td>
                    <td class="numeric">${{ number_format((float) $grupo['subtotal']['total'], 2) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    @endforeach

    <table class="summary">
        <tr class="grand-total">
            <th>Totales</th>
            <th>Subtotal</th>
            <th>IVA</th>
            <th>Total</th>
        </tr>
        <tr>
            <td>General</td>
            <td>${{ number_format((float) $totales['subtotal'], 2) }}</td>
            <td>${{ number_format((float) $totales['iva'], 2) }}</td>
            <td>${{ number_format((float) $totales['total'], 2) }}</td>
        </tr>
    </table>
</body>
</html>
