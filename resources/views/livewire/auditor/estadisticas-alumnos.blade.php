{{--
    #162: estadísticas de alumnos por carrera (App\Livewire\Auditor\EstadisticasAlumnos). Solo lectura.
    El gráfico es decorativo (aria-hidden): los mismos números están en la tabla de abajo, que es la
    alternativa de texto. En el celular la tabla se apila en tarjetas (una por carrera).
--}}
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
        'sin_dato' => ['Sin dato', 'bg-borde'],
    ];
    $columnas = ['varones' => 'Varones', 'mujeres' => 'Mujeres', 'sin_dato' => 'Sin dato', 'total' => 'Total',
                 'aprobados' => 'Aprobados', 'desaprobados' => 'Desaprobados', 'abandono' => 'Abandono',
                 'cursando' => 'Cursando', 'bajas' => 'De baja'];
    $pct = fn (int $n, int $de) => $de > 0 ? round(100 * $n / $de) : 0;
    $numero = fn (?float $v, string $sufijo = '') => $v === null ? '—' : number_format($v, 1, ',', '.').$sufijo;
@endphp

<section aria-labelledby="titulo-estadisticas" class="mt-10">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="etiqueta">Solo lectura</p>
            <h2 id="titulo-estadisticas" class="m-0 font-titulos text-2xl font-bold text-navy-900 md:text-3xl">Estadísticas de alumnos</h2>
            <p class="mt-1 mb-0 text-texto-suave">Por carrera (plan de estudio){{ $filtros ? ' · '.$filtros : '' }}.</p>
        </div>
        @if ($urlPdf && $total && $total['total'] > 0)
            <a href="{{ $urlPdf }}" class="boton boton-principal w-full sm:w-auto">
                <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>
                Descargar PDF
            </a>
        @endif
    </div>

    {{-- Filtros --}}
    @if (count($periodos) > 0)
        <div class="mb-5 grid gap-3 sm:grid-cols-2 lg:max-w-2xl">
            <label class="flex flex-col gap-1 font-semibold">
                Período lectivo
                <select wire:model.live="periodoId" class="min-h-11 font-normal">
                    @foreach ($periodos as $id => $nombre)
                        <option value="{{ $id }}">{{ $nombre }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex flex-col gap-1 font-semibold">
                Sede
                <select wire:model.live="sedeId" class="min-h-11 font-normal">
                    <option value="">Todas las sedes</option>
                    @foreach ($sedes as $id => $nombre)
                        <option value="{{ $id }}">{{ $nombre }}</option>
                    @endforeach
                </select>
            </label>
        </div>
    @endif

    <div wire:loading.class="opacity-60" class="transition-opacity">
    @if (! $total || $total['total'] === 0)
        <p class="tarjeta m-0 p-5 text-texto-suave">Todavía no hay datos para este período.</p>
    @else
        {{-- Números generales --}}
        <ul class="m-0 mb-6 grid list-none grid-cols-2 gap-3 p-0 lg:grid-cols-4">
            @foreach ([
                ['Alumnos', $total['total'], 'en '.count($planes).(count($planes) === 1 ? ' carrera' : ' carreras')],
                ['Aprobados', $pct($total['aprobados'], $total['total']).' %', $total['aprobados'].' de '.$total['total']],
                ['Promedio', $numero($total['promedio']), 'de las notas finales'],
                ['Asistencia', $numero($total['asistencia'], ' %'), 'sobre clases dictadas'],
            ] as [$titulo, $valor, $detalle])
                <li class="tarjeta flex flex-col gap-1 p-4 md:p-5">
                    <span class="text-sm font-bold text-texto-suave">{{ $titulo }}</span>
                    <span class="whitespace-nowrap font-titulos text-2xl font-bold text-navy-900 md:text-3xl">{{ $valor }}</span>
                    <span class="text-sm text-texto-suave">{{ $detalle }}</span>
                </li>
            @endforeach
        </ul>

        {{-- Gráfico: una barra por carrera (100 % = sus alumnos); arriba el estado académico, abajo el género --}}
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
                @foreach ($planes as $p)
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

        {{-- Tabla equivalente (alternativa de texto del gráfico) --}}
        <table class="tabla-apilada tarjeta overflow-hidden">
            <caption class="sr-only">Estadísticas de alumnos por carrera. {{ $filtros }}</caption>
            <thead>
                <tr class="bg-fondo-suave">
                    <th scope="col">Carrera</th>
                    @foreach ($columnas as $texto)
                        <th scope="col" class="text-right">{{ $texto }}</th>
                    @endforeach
                    <th scope="col" class="text-right">Promedio</th>
                    <th scope="col" class="text-right">Asistencia</th>
                </tr>
            </thead>
            <tbody>
                @foreach ([...$planes, $total] as $p)
                    <tr @class(['font-bold bg-fondo-suave' => $p['plan_id'] === 0])>
                        <th scope="row" class="text-left font-semibold">{{ $p['plan'] }}</th>
                        @foreach ($columnas as $clave => $texto)
                            <td data-etiqueta="{{ $texto }}" class="text-right tabular-nums">{{ $p[$clave] }}</td>
                        @endforeach
                        <td data-etiqueta="Promedio" class="text-right tabular-nums">{{ $numero($p['promedio']) }}</td>
                        <td data-etiqueta="Asistencia" class="text-right tabular-nums">{{ $numero($p['asistencia'], ' %') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="mt-3 mb-0 text-sm text-texto-suave">
            <strong>Abandono:</strong> inscripción activa con las últimas {{ $abandono }} clases dictadas seguidas en «ausente» (justificadas y llegadas tarde no cuentan; si vuelve a venir, deja de contar).
            <strong>Desaprobados:</strong> alguna materia con nota final menor a la de aprobación, o libre.
            <strong>Sin dato:</strong> no informó el género o eligió «Prefiero no decirlo».
        </p>
    @endif
    </div>
</section>
