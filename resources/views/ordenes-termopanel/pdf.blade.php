<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        * { font-family: DejaVu Sans, sans-serif; }
        body { font-size: 11px; color: #222; margin: 0; }
        h1 { margin: 0; font-size: 18px; color: #6a1b9a; }
        .sub { color: #555; font-size: 10px; margin: 2px 0 10px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #6a1b9a; color: #fff; padding: 5px 6px; text-align: left; font-size: 10px; }
        td { padding: 5px 6px; border-bottom: 1px solid #ddd; font-size: 11px; vertical-align: top; }
        tr:nth-child(even) td { background: #f7f4fa; }
        .c { text-align: center; }
        .n { text-align: right; white-space: nowrap; }
        .sep { font-weight: bold; }
        .det { font-weight: bold; color: #b71c1c; }
        .tot td { font-weight: bold; border-top: 2px solid #6a1b9a; background: #ede7f6 !important; }
        .nota { font-size: 9px; color: #777; margin-top: 8px; }
    </style>
</head>
<body>
    <h1>Orden de trabajo — Termopaneles</h1>
    <div class="sub">Vialum · {{ $fecha }} · Medidas en mm. «Vidrio» = medida de corte de cada cristal; «Separador» = corte de las 4 piezas del marco (2 de ancho y 2 de alto).</div>

    <table>
        <thead>
            <tr>
                <th>Cliente</th>
                <th>Ventana</th>
                <th class="n">Ancho vidrio</th>
                <th class="n">Alto vidrio</th>
                <th class="c">Cant.</th>
                <th>Composición</th>
                <th class="n">Separador ancho (×2)</th>
                <th class="n">Separador alto (×2)</th>
                <th>Color separador</th>
                <th>Detalle / observaciones</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($filas as $f)
                <tr>
                    <td>{{ $f['cliente'] }}</td>
                    <td>{{ $f['ventana'] }}</td>
                    <td class="n">{{ $f['ancho_mm'] }}</td>
                    <td class="n">{{ $f['alto_mm'] }}</td>
                    <td class="c"><strong>{{ $f['cantidad'] }}</strong></td>
                    <td>{{ $f['composicion'] }}</td>
                    <td class="n">{{ $f['sep_ancho_mm'] }}</td>
                    <td class="n">{{ $f['sep_alto_mm'] }}</td>
                    <td class="sep">{{ $f['separador'] ?: '—' }}</td>
                    <td>
                        @if (($f['tipo_vidrio'] ?? 'claro') !== 'claro')<span class="det">{{ strtoupper($f['tipo_vidrio']) }}</span>@endif
                        {{ $f['observaciones'] }}
                    </td>
                </tr>
            @endforeach
            <tr class="tot">
                <td colspan="4">Total</td>
                <td class="c">{{ $totales['termos'] }}</td>
                <td colspan="5">{{ $totales['m2'] }} m² · {{ $totales['ml'] }} ml</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
