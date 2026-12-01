{{--
    #156: calendario chico del mes para la oferta (arriba a la izquierda).
    Marca los días con eventos públicos y el día de hoy; abajo, las próximas fechas.
    Las flechas cambian de mes con ?mes=AAAA-MM (enlaces GET: funcionan sin JavaScript) y conservan la sede elegida.
    Uso: <x-oferta.mini-calendario :inicio="$mesInicio" :eventos="$eventosMes" :proximos="$proximos"
                                   :anterior="$mesAnterior" :siguiente="$mesSiguiente" :sede="$sedeId" />
--}}
@props(['inicio', 'eventos', 'proximos', 'anterior', 'siguiente', 'sede' => null])

@php
    $fin = $inicio->copy()->endOfMonth();
    $hoy = now()->toDateString();

    // Eventos de cada día del mes (un evento de varios días marca todos sus días)
    $porDia = [];
    foreach ($eventos as $evento) {
        $desde = $evento->fecha_inicio->copy()->startOfDay()->max($inicio);
        $hasta = ($evento->fecha_fin ?? $evento->fecha_inicio)->copy()->startOfDay()->min($fin);
        for ($d = $desde->copy(); $d->lte($hasta); $d->addDay()) {
            $porDia[$d->day][] = $evento;
        }
    }

    $vacios = $inicio->dayOfWeekIso - 1;   // la semana empieza el lunes
    $dias = $inicio->daysInMonth;
    $parametros = fn (string $mes) => array_filter(['mes' => $mes, 'sede' => $sede]);
@endphp

<section aria-labelledby="titulo-calendario" class="tarjeta p-5">
    <div class="mb-3 flex items-center justify-between gap-2">
        <a href="{{ route('oferta', $parametros($anterior)) }}" class="boton inline-flex size-11 items-center justify-center rounded-full text-primario no-underline hover:bg-primario-claro"
           aria-label="Mes anterior">
            <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg>
        </a>
        <h2 id="titulo-calendario" class="m-0 whitespace-nowrap font-titulos text-lg font-bold capitalize text-navy-900">{{ $inicio->translatedFormat('F Y') }}</h2>
        <a href="{{ route('oferta', $parametros($siguiente)) }}" class="boton inline-flex size-11 items-center justify-center rounded-full text-primario no-underline hover:bg-primario-claro"
           aria-label="Mes siguiente">
            <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
        </a>
    </div>

    <div class="grid grid-cols-7 gap-1 text-center text-sm">
        @foreach (['Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá', 'Do'] as $nombre)
            <span class="py-1 text-xs font-bold uppercase text-texto-suave" aria-hidden="true">{{ $nombre }}</span>
        @endforeach
        @for ($i = 0; $i < $vacios; $i++)
            <span aria-hidden="true"></span>
        @endfor
        @for ($dia = 1; $dia <= $dias; $dia++)
            @php
                $fecha = $inicio->copy()->day($dia);
                $deHoy = $fecha->toDateString() === $hoy;
                $delDia = collect($porDia[$dia] ?? []);
                $titulos = $delDia->pluck('titulo')->all();
                // Color por tipo: feriado en rojo, institucional en azul, el resto (receso, otros) en celeste
                $tipo = $delDia->contains('tipo', 'feriado') ? 'feriado'
                      : ($delDia->contains('tipo', 'institucional') ? 'institucional' : ($titulos ? 'otro' : null));
            @endphp
            <span @if ($titulos) title="{{ implode(' · ', $titulos) }}" @endif
                  @class([
                      'relative flex aspect-square items-center justify-center rounded-full',
                      'bg-error font-bold text-white' => $tipo === 'feriado',
                      'bg-primario font-bold text-white' => $tipo === 'institucional',
                      'bg-primario-suave font-semibold text-primario' => $tipo === 'otro',
                      'ring-2 ring-primario font-bold text-primario' => $deHoy && ! $titulos,
                      'ring-2 ring-offset-2 ring-amber-700' => $deHoy && $titulos,
                      'text-texto' => ! $titulos && ! $deHoy,
                  ])>
                {{ $dia }}
                @if ($deHoy)<span class="sr-only"> (hoy)</span>@endif
                @if ($titulos)<span class="sr-only">: {{ implode(', ', $titulos) }}</span>@endif
            </span>
        @endfor
    </div>

    <p class="mt-3 mb-0 flex flex-wrap gap-x-4 gap-y-1 text-xs text-texto-suave">
        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-full bg-primario" aria-hidden="true"></span>Institucional</span>
        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-full bg-error" aria-hidden="true"></span>Feriado</span>
        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-full bg-primario-suave" aria-hidden="true"></span>Receso y otras</span>
        <span class="inline-flex items-center gap-1.5"><span class="size-3 rounded-full ring-2 ring-primario" aria-hidden="true"></span>Hoy</span>
    </p>

    <h3 class="mt-5 mb-1 font-titulos text-lg font-bold text-navy-900">Próximas fechas</h3>
    @if ($proximos->isEmpty())
        <p class="m-0 text-sm text-texto-suave">No hay fechas próximas cargadas.</p>
    @else
        <ul class="m-0 flex list-none flex-col p-0">
            @foreach ($proximos as $evento)
                @php $f = $evento->fecha_inicio->locale('es'); @endphp
                <li class="flex gap-3 border-b border-borde py-2.5 last:border-b-0">
                    <time datetime="{{ $f->toDateString() }}" class="w-12 shrink-0 rounded-lg bg-primario-claro py-1 text-center text-primario">
                        <span class="block font-titulos text-lg font-semibold leading-none">{{ $f->format('d') }}</span>
                        <span class="block text-xs font-semibold uppercase">{{ $f->translatedFormat('M') }}</span>
                    </time>
                    <div class="min-w-0">
                        <p class="m-0 font-semibold leading-snug">{{ $evento->titulo }}</p>
                        <p class="m-0 text-sm text-texto-suave">{{ $evento->tipoTexto() }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    <a href="{{ route('calendario', ['mes' => $inicio->format('Y-m')]) }}" class="boton boton-secundario mt-4 w-full text-sm">
        Ver el calendario académico
        <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
    </a>
</section>
