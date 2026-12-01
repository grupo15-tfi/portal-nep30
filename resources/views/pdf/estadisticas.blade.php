{{--
    #162: estadísticas de alumnos por carrera en PDF. Lo arma dompdf (como el historial, #126):
    CSS simple, tablas y DejaVu Sans (tildes y ñ). El gráfico es HTML/CSS, sin JavaScript.
    Solo cantidades y promedios: sin nombres, DNI ni datos individuales.
--}}
@php
    $num = fn (?float $v, string $s = '') => $v === null ? '—' : number_format($v, 1, ',', '.').$s;
    $estados = ['aprobados' => ['Aprobados', '#24693F'], 'cursando' => ['Cursando', '#23358C'], 'desaprobados' => ['Desaprobados', '#B83227'],
                'abandono' => ['Abandono', '#8A5300'], 'bajas' => ['De baja', '#6B7280']];
    $generos = ['mujeres' => ['Mujeres', '#B83280'], 'varones' => ['Varones', '#5B8DEF'], 'sin_dato' => ['Sin dato', '#C9CED8']];
    $columnas = ['varones' => 'Varones', 'mujeres' => 'Mujeres', 'sin_dato' => 'Sin dato', 'total' => 'Total', 'aprobados' => 'Aprob.',
                 'desaprobados' => 'Desaprob.', 'abandono' => 'Abandono', 'cursando' => 'Cursando', 'bajas' => 'De baja'];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Estadísticas de alumnos · {{ $filtros }}</title>
    <style>
        @page { margin: 14mm 14mm 18mm 14mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #1f2937; }
        .encabezado { width: 100%; border-bottom: 2px solid #16225E; padding-bottom: 6pt; margin-bottom: 10pt; }
        .encabezado td { vertical-align: middle; }
        .institucion { font-size: 12pt; font-weight: bold; color: #16225E; }
        .gris { color: #6b7280; }
        h1 { font-size: 15pt; margin: 0 0 2pt 0; color: #16225E; }
        h2 { font-size: 12pt; margin: 0 0 6pt 0; color: #16225E; }
        .resumen { width: 100%; border-collapse: separate; border-spacing: 6pt 0; margin: 8pt -6pt 12pt -6pt; }
        .resumen td { background: #F5F8FD; border: 1px solid #D3E2F7; padding: 6pt 8pt; width: 25%; }
        .resumen .valor { font-size: 15pt; font-weight: bold; color: #16225E; }
        table.datos { width: 100%; border-collapse: collapse; margin-bottom: 10pt; page-break-inside: avoid; }
        .datos th { background: #16225E; color: #fff; font-size: 8pt; padding: 4pt; text-align: right; }
        .datos th.izq, .datos td.izq { text-align: left; }
        .datos td { border-bottom: 1px solid #d1d5db; padding: 2.5pt 4pt; text-align: right; }
        .datos tr.total td { font-weight: bold; background: #F5F8FD; border-top: 1.5px solid #16225E; }
        .barras { width: 100%; border-collapse: collapse; margin-bottom: 8pt; }
        .barras td { padding: 2pt 4pt; vertical-align: middle; }
        .barra { width: 100%; height: 9pt; border-collapse: collapse; }
        .barra td { padding: 0; height: 9pt; }
        .leyenda span { display: inline-block; margin-right: 10pt; }
        .cuadro { display: inline-block; width: 7pt; height: 7pt; margin-right: 3pt; }
        .nota { font-size: 8pt; color: #4b5563; }
        .pie { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #6b7280; border-top: 1px solid #d1d5db; padding-top: 3pt; }
    </style>
</head>
<body>
    <table class="encabezado">
        <tr>
            <td style="width: 50px"><img src="{{ public_path('img/sello.png') }}" width="44" height="44" alt="Sello"></td>
            <td>
                <div class="institucion">Núcleo de Educación Permanente y Formación Profesional N.º 30</div>
                <div class="gris">«Hna. María Delgado Valero» · Formosa</div>
            </td>
            <td style="text-align: right" class="gris">Emitido el {{ $emitido->format('d/m/Y H:i') }}</td>
        </tr>
    </table>

    <h1>Estadísticas de alumnos por carrera</h1>
    <div class="gris">Filtros: {{ $filtros }} · solo cantidades y promedios, sin datos personales</div>

    @if (! $total || $total['total'] === 0)
        <p>Todavía no hay datos para este período.</p>
    @else
        <table class="resumen">
            <tr>
                <td><div class="gris">Alumnos</div><div class="valor">{{ $total['total'] }}</div></td>
                <td><div class="gris">Aprobados</div><div class="valor">{{ round(100 * $total['aprobados'] / $total['total']) }} %</div></td>
                <td><div class="gris">Promedio (notas finales)</div><div class="valor">{{ $num($total['promedio']) }}</div></td>
                <td><div class="gris">Asistencia</div><div class="valor">{{ $num($total['asistencia'], ' %') }}</div></td>
            </tr>
        </table>

        <table class="datos">
            <thead>
                <tr>
                    <th class="izq">Carrera</th>
                    @foreach ($columnas as $texto)<th>{{ $texto }}</th>@endforeach
                    <th>Promedio</th><th>Asistencia</th>
                </tr>
            </thead>
            <tbody>
                @foreach ([...$planes, $total] as $p)
                    <tr @if ($p['plan_id'] === 0) class="total" @endif>
                        <td class="izq">{{ $p['plan'] }}</td>
                        @foreach ($columnas as $c => $texto)<td>{{ $p[$c] }}</td>@endforeach
                        <td>{{ $num($p['promedio']) }}</td>
                        <td>{{ $num($p['asistencia'], ' %') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{-- El gráfico va en una hoja aparte, así la tabla con su total queda entera en la primera --}}
        <div style="page-break-before: always"></div>
        <h2>Distribución por carrera</h2>
        @foreach (['Estado académico (barra gruesa)' => $estados, 'Género (barra fina)' => $generos] as $grupo => $items)
            <div class="leyenda nota" style="margin-bottom: 2pt">
                <strong>{{ $grupo }}:</strong>
                @foreach ($items as [$texto, $color])
                    <span><span class="cuadro" style="background: {{ $color }}"></span>{{ $texto }}</span>
                @endforeach
            </div>
        @endforeach
        <table class="barras">
            @foreach ($planes as $p)
                <tr>
                    <td style="width: 34%">{{ $p['plan'] }} <span class="gris">({{ $p['total'] }})</span></td>
                    <td>
                        <table class="barra"><tr>
                            @foreach ($estados as $c => [$texto, $color])
                                @if ($p[$c] > 0)<td style="width: {{ round(100 * $p[$c] / $p['total'], 2) }}%; background: {{ $color }}"></td>@endif
                            @endforeach
                        </tr></table>
                        <table class="barra" style="height: 5pt; margin-top: 1.5pt"><tr>
                            @foreach ($generos as $c => [$texto, $color])
                                @if ($p[$c] > 0)<td style="height: 5pt; width: {{ round(100 * $p[$c] / $p['total'], 2) }}%; background: {{ $color }}"></td>@endif
                            @endforeach
                        </tr></table>
                    </td>
                </tr>
            @endforeach
        </table>

        <p class="nota">
            <strong>Abandono:</strong> inscripción activa con las últimas {{ $abandono }} clases dictadas seguidas en «ausente».
            <strong>Desaprobados:</strong> alguna materia con nota final menor a la de aprobación del plan, o libre.
            <strong>Promedio:</strong> de las notas finales. <strong>Asistencia:</strong> presente, tarde y justificado sobre las clases dictadas.
            <strong>Sin dato:</strong> no informó el género o eligió «Prefiero no decirlo».
        </p>
    @endif

    <div class="pie">Portal N.E.P. y F.P. N.º 30 · Estadísticas de alumnos · Uso interno de la institución (Ley 25.326)</div>
</body>
</html>
