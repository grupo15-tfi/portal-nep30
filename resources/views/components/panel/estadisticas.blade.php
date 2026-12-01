{{--
    #162: estadísticas de alumnos por plan, en el Inicio del Administrador y del Auditor (solo lectura).
    Los datos salen de App\Queries\EstadisticasDeAlumnos::de(). El gráfico es decorativo (aria-hidden):
    los mismos números están en la tabla, que en el celular se apila en tarjetas.
    Uso: <x-panel.estadisticas :datos="$datos" :ruta-pdf="'admin.estadisticas.pdf'" />
--}}
@props(['datos', 'rutaPdf'])

@php
    $estados = [
        'aprobados'    => ['Aprobados', 'bg-exito'],
        'cursando'     => ['Cursando', 'bg-primario'],
        'desaprobados' => ['Desaprobados', 'bg-error'],
        'abandono'     => ['Abandono', 'bg-amber-700'],
        'bajas'        => ['De baja', 'bg-texto-suave'],
    ];
    $generos = [
        'mujeres'  => ['Mujeres', 'bg-[#B83280]'],
        'varones'  => ['Varones', 'bg-[#5B8DEF]'],
        'x'        => ['X', 'bg-[#2F8A8A]'],
        'sin_dato' => ['Sin dato', 'bg-borde'],
    ];
    $t = $datos['total'];
    $pct = fn (int $n, int $total) => $total > 0 ? round(100 * $n / $total) : 0;
    $numero = fn (?float $v, string $sufijo = '') => $v === null ? '—' : number_format($v, 1, ',', '.').$sufijo;
@endphp

<section aria-labelledby="titulo-estadisticas" class="mt-10">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="etiqueta">Solo lectura</p>
            <h2 id="titulo-estadisticas" class="m-0 font-titulos text-2xl font-bold text-navy-900 md:text-3xl">Estadísticas de alumnos</h2>
            <p class="mt-1 mb-0 text-texto-suave">Por plan de estudio{{ $datos['periodo'] ? ' · período '.$datos['periodo']['nombre'] : '' }}.</p>
        </div>
        @if ($datos['periodo'])
            <div class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row sm:items-end">
                @if (count($datos['periodos']) > 1)
                    <form method="GET" class="m-0 flex items-end gap-2">
                        <label class="flex flex-col gap-1 text-sm font-semibold">
                            Período
                            <select name="periodo" class="min-h-11 w-auto" onchange="this.form.submit()">
                                @foreach ($datos['periodos'] as $id => $nombre)
                                    <option value="{{ $id }}" @selected($id === $datos['periodo']['id'])>{{ $nombre }}</option>
                                @endforeach
                            </select>
                        </label>
                        <noscript><button type="submit" class="min-h-11">Ver</button></noscript>
                    </form>
                @endif
                <a href="{{ route($rutaPdf, ['periodo' => $datos['periodo']['id']]) }}" class="boton boton-principal">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>
                    Descargar PDF
                </a>
            </div>
        @endif
    </div>

    @if ($t['total'] === 0)
        <p class="tarjeta m-0 p-5 text-texto-suave">Todavía no hay alumnos inscriptos en este período.</p>
    @else
        {{-- Números generales --}}
        <ul class="m-0 mb-6 grid list-none grid-cols-2 gap-3 p-0 lg:grid-cols-4">
            @foreach ([
                ['Alumnos', $t['total'], 'en '.count($datos['planes']).(count($datos['planes']) === 1 ? ' plan' : ' planes')],
                ['Aprobados', $pct($t['aprobados'], $t['total']).' %', $t['aprobados'].' de '.$t['total']],
                ['Promedio de notas', $numero($t['promedio']), 'de todas las notas cargadas'],
                ['Asistencia', $numero($t['asistencia'], ' %'), 'presentes sobre clases dictadas'],
            ] as [$titulo, $valor, $detalle])
                <li class="tarjeta flex flex-col gap-1 p-4 md:p-5">
                    <span class="text-sm font-bold text-texto-suave">{{ $titulo }}</span>
                    <span class="whitespace-nowrap font-titulos text-2xl font-bold text-navy-900 md:text-3xl">{{ $valor }}</span>
                    <span class="text-sm text-texto-suave">{{ $detalle }}</span>
                </li>
            @endforeach
        </ul>

        {{-- Gráfico: una barra por plan, estado académico arriba y género abajo (100 % = alumnos del plan) --}}
        <div class="tarjeta mb-6 p-5 md:p-6" aria-hidden="true">
            <div class="mb-4 flex flex-col gap-1 text-sm text-texto-suave">
                @foreach (['Estado académico (barra gruesa)' => $estados, 'Género (barra fina)' => $generos] as $grupo => $items)
                    <p class="m-0 flex flex-wrap items-center gap-x-4 gap-y-1">
                        <span class="font-bold text-texto">{{ $grupo }}:</span>
                        @foreach ($items as [$texto, $color])
                            <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-sm {{ $color }}"></span>{{ $texto }}</span>
                        @endforeach
                    </p>
                @endforeach
            </div>
            <ul class="m-0 flex list-none flex-col gap-4 p-0">
                @foreach ($datos['planes'] as $p)
                    <li>
                        <p class="mt-0 mb-1 flex justify-between gap-3 text-sm">
                            <span class="font-semibold text-texto">{{ $p['plan'] }}</span>
                            <span class="shrink-0 text-texto-suave">{{ $p['total'] }} {{ $p['total'] === 1 ? 'alumno' : 'alumnos' }}</span>
                        </p>
                        <span class="flex h-4 overflow-hidden rounded-full bg-fondo-suave">
                            @foreach ($estados as $clave => [$texto, $color])
                                @if ($p[$clave] > 0)
                                    <span class="{{ $color }}" style="width: {{ 100 * $p[$clave] / $p['total'] }}%" title="{{ $texto }}: {{ $p[$clave] }}"></span>
                                @endif
                            @endforeach
                        </span>
                        <span class="mt-1 flex h-2 overflow-hidden rounded-full bg-fondo-suave">
                            @foreach ($generos as $clave => [$texto, $color])
                                @if ($p[$clave] > 0)
                                    <span class="{{ $color }}" style="width: {{ 100 * $p[$clave] / $p['total'] }}%" title="{{ $texto }}: {{ $p[$clave] }}"></span>
                                @endif
                            @endforeach
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- Tabla con todos los números (en el celular, una tarjeta por plan) --}}
        <table class="tabla-apilada tarjeta overflow-hidden">
            <caption class="sr-only">Estadísticas de alumnos por plan de estudio, período {{ $datos['periodo']['nombre'] }}</caption>
            <thead>
                <tr class="bg-fondo-suave">
                    <th scope="col">Plan</th>
                    <th scope="col" class="text-right">Total</th>
                    <th scope="col" class="text-right">Mujeres</th>
                    <th scope="col" class="text-right">Varones</th>
                    <th scope="col" class="text-right">X</th>
                    <th scope="col" class="text-right">Sin dato</th>
                    <th scope="col" class="text-right">Aprob.</th>
                    <th scope="col" class="text-right">Desaprob.</th>
                    <th scope="col" class="text-right">Abandono</th>
                    <th scope="col" class="text-right">Cursando</th>
                    <th scope="col" class="text-right">De baja</th>
                    <th scope="col" class="text-right">Promedio</th>
                    <th scope="col" class="text-right">Asistencia</th>
                </tr>
            </thead>
            <tbody>
                @foreach ([...$datos['planes'], $t] as $p)
                    @php $esTotal = $p['plan_id'] === 0; @endphp
                    <tr @class(['font-bold bg-fondo-suave' => $esTotal])>
                        <th scope="row" data-etiqueta="Plan" class="text-left font-semibold">{{ $p['plan'] }}</th>
                        @foreach (['total' => 'Total', 'mujeres' => 'Mujeres', 'varones' => 'Varones', 'x' => 'X', 'sin_dato' => 'Sin dato',
                                   'aprobados' => 'Aprobados', 'desaprobados' => 'Desaprobados', 'abandono' => 'Abandono',
                                   'cursando' => 'Cursando', 'bajas' => 'De baja'] as $clave => $texto)
                            <td data-etiqueta="{{ $texto }}" class="text-right tabular-nums">{{ $p[$clave] }}</td>
                        @endforeach
                        <td data-etiqueta="Promedio" class="text-right tabular-nums">{{ $numero($p['promedio']) }}</td>
                        <td data-etiqueta="Asistencia" class="text-right tabular-nums">{{ $numero($p['asistencia'], ' %') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="mt-3 mb-0 text-sm text-texto-suave">
            <strong>Abandono:</strong> inscripción activa con las últimas {{ $datos['abandono'] }} clases dictadas de su curso en «ausente» (si vuelve a venir, deja de contar).
            <strong>Desaprobados:</strong> algún módulo libre o con nota final menor a la de aprobación.
            <strong>Sin dato:</strong> no informó el género o eligió «Prefiero no decirlo».
        </p>
    @endif
</section>
