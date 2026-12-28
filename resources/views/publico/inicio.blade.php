@extends('layouts.publico')

@section('titulo', 'Inicio')

{{--
    #60: Inicio según «Visión a futuro» (#36), aprobado por Aguayo el 26/10 sin el lema.
    El título y el texto de la portada salen de la sección «inicio» (editable desde el panel, HU10).
--}}
@php
    // «Encontrar mi sede más cercana» lleva al mapa (HU03, #49); si todavía no está integrado, a la oferta
    $urlSedes = Route::has('sedes.mapa') ? route('sedes.mapa') : route('oferta');
    // #156: el mapa con «Usar mi ubicación» también está en el Inicio; el botón de la portada baja hasta él
    $conMapa = Route::has('sedes.datos') && Route::has('sedes.cercanas');
@endphp

@if ($conMapa)
    @push('vite')
        {{-- Lighthouse: abre antes la conexión con el servidor de mosaicos del mapa --}}
        <link rel="preconnect" href="https://tile.openstreetmap.org">
        @vite('resources/js/mapa-inicio.js')
    @endpush
@endif

@section('contenido')
    {{--
        Portada. #155: dos columnas; a la derecha la foto o el video (HU10) y, si no hay, el sello.
        #156: franja azul de borde a borde. El fondo se estira a los costados con box-shadow + clip-path,
        así el texto queda alineado con el resto de la página y no aparece desplazamiento lateral.
    --}}
    <section aria-labelledby="titulo-inicio" class="relative -mt-8 mb-14 bg-navy-900 text-white [box-shadow:0_0_0_100vmax_var(--color-navy-900)] [clip-path:inset(0_-100vmax)]">
        <span class="pointer-events-none absolute -top-40 right-[-10rem] size-[40rem] rounded-full border border-white/10" aria-hidden="true"></span>
        <span class="pointer-events-none absolute -bottom-48 left-[-8rem] size-96 rounded-full border border-white/10" aria-hidden="true"></span>
        <span class="pointer-events-none absolute top-10 right-1/3 size-3 rotate-12 rounded-sm bg-amber-100/70" aria-hidden="true"></span>
        <span class="pointer-events-none absolute bottom-16 right-[12%] size-2.5 -rotate-12 rounded-sm bg-primario-suave/70" aria-hidden="true"></span>

        <div class="relative grid items-center gap-10 py-12 md:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] md:gap-12 md:py-20">
            <div>
                <a href="{{ route('oferta') }}" class="boton mb-5 inline-flex min-h-9 items-center gap-2 rounded-full bg-white/10 px-4 text-sm font-bold text-white no-underline ring-1 ring-white/20 hover:bg-white/20 hover:text-white">
                    <span class="size-2 rounded-full bg-[#5CD08A]" aria-hidden="true"></span>
                    Preinscripción en línea abierta
                </a>
                <p class="etiqueta text-primario-suave">Formación profesional · Educación permanente · Formosa</p>
                <h1 id="titulo-inicio" class="titulo-pagina text-white">{{ $seccion->titulo }}</h1>
                <div class="subtitulo mb-8 text-primario-suave">{!! nl2br(e($seccion->contenido)) !!}</div>
                <p class="mb-0 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                    <a href="{{ route('oferta') }}" class="boton boton-principal bg-white text-primario hover:bg-primario-claro hover:text-primario">
                        Ver oferta educativa
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                    <a href="{{ $conMapa ? '#sede-cercana' : $urlSedes }}" class="boton boton-secundario bg-white/10 text-white ring-1 ring-white/30 hover:bg-white/20 hover:text-white">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        Encontrar mi sede más cercana
                    </a>
                </p>
            </div>
            {{-- Foto real de la sede, con autorización (Ley 25.326), y video de YouTube (HU10) --}}
            @if ($seccion->imagen_ruta || $seccion->video_url)
                <div class="flex flex-col gap-4">
                    @if ($seccion->imagen_ruta)
                        <img src="{{ asset('storage/'.$seccion->imagen_ruta) }}" alt="Sede del N.E.P. y F.P. N.º 30"
                             width="640" height="400" decoding="async" class="aspect-[16/10] w-full rounded-3xl object-cover ring-1 ring-white/20">
                    @endif
                    <x-video-youtube :url="$seccion->video_url" :titulo="$seccion->titulo" class="mb-0" />
                </div>
            @else
                <div class="flex items-center justify-center" aria-hidden="true">
                    <span class="relative flex size-60 items-center justify-center rounded-full bg-white/5 ring-1 ring-white/10 md:size-80">
                        <span class="absolute inset-6 rounded-full ring-1 ring-white/10 md:inset-8"></span>
                        <img src="{{ asset('img/sello-blanco.png') }}" alt="" width="176" height="176" class="size-36 rounded-full ring-8 ring-white/10 md:size-44">
                    </span>
                </div>
            @endif
        </div>
    </section>

    {{-- Los 4 valores --}}
    {{--
        #156: «Qué ofrecemos» con números reales de la oferta vigente; cada tarjeta lleva a donde se sigue
        (oferta, mapa de sedes o preinscripción). Toda la tarjeta es el enlace: más fácil de tocar en el celular.
    --}}
    @php
        $urlCercana = $conMapa ? '#sede-cercana' : $urlSedes;
        $valores = [
            ['Formación para el trabajo', 'Cursos con salida laboral, dictados por instructores de la institución.',
             'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z',
             'bg-primario-claro text-primario', 'border-primario', $resumen['oficios'], $resumen['oficios'] === 1 ? 'oficio' : 'oficios', route('oferta'), 'Ver los cursos'],
            ['Terminá la primaria', 'Terminalidad primaria para adultos: alfabetización, formación integral y por proyectos.',
             'M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2zM22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7z',
             'bg-exito-claro text-exito', 'border-exito', $resumen['terminalidad'], $resumen['terminalidad'] === 1 ? 'nivel' : 'niveles', route('oferta'), 'Ver horarios'],
            ['Sedes cerca de tu barrio', 'Sede central en el barrio Luján y anexos en distintos barrios de Formosa.',
             'M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0zM12 13a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
             'bg-amber-100 text-amber-700', 'border-amber-700', $resumen['sedes'], $resumen['sedes'] === 1 ? 'sede' : 'sedes y anexos', $urlCercana, 'Buscar la más cercana'],
            ['Preinscripción en línea', 'Elegí curso, sede y turno desde el celular. Si no hay cupo, quedás en lista de espera.',
             'M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zM12 18h.01',
             'bg-primario-claro text-primario', 'border-primario', $resumen['cursos'], $resumen['cursos'] === 1 ? 'curso abierto' : 'cursos abiertos', route('oferta'), 'Preinscribirme'],
        ];
    @endphp
    <section aria-labelledby="titulo-valores" class="mb-14 rounded-3xl bg-fondo-suave p-5 md:p-8">
        <div class="mb-6">
            <p class="etiqueta">Qué ofrecemos</p>
            <h2 id="titulo-valores" class="m-0 font-titulos text-3xl font-bold tracking-[-0.02em] text-navy-900 md:text-4xl">Estudiá cerca de tu casa y con salida laboral</h2>
        </div>
        <ul class="m-0 grid list-none gap-4 p-0 sm:grid-cols-2 lg:grid-cols-4 md:gap-5">
            @foreach ($valores as [$titulo, $texto, $icono, $colores, $borde, $numero, $unidad, $enlace, $accion])
                <li class="flex">
                    <a href="{{ $enlace }}"
                       class="tarjeta tarjeta-enlace group flex w-full flex-col gap-3 border-t-4 {{ $borde }} p-5 text-inherit no-underline transition hover:-translate-y-1 hover:shadow-xl md:p-6 motion-reduce:hover:translate-y-0">
                        <span class="flex items-center justify-between gap-3">
                            <span class="inline-flex size-12 shrink-0 items-center justify-center rounded-xl {{ $colores }}" aria-hidden="true">
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icono }}"/></svg>
                            </span>
                            @if ($numero > 0)
                                <span class="text-right leading-none">
                                    <span class="block font-titulos text-3xl font-bold text-navy-900">{{ $numero }}</span>
                                    <span class="text-xs font-bold uppercase tracking-wide text-texto-suave">{{ $unidad }}</span>
                                </span>
                            @endif
                        </span>
                        <h3 class="m-0 font-titulos text-xl font-semibold leading-snug text-navy-900">{{ $titulo }}</h3>
                        <span class="text-texto-suave">{{ $texto }}</span>
                        <span class="mt-auto inline-flex items-center gap-1.5 pt-1 font-bold text-primario group-hover:underline">
                            {{ $accion }}
                            <svg aria-hidden="true" class="size-4 transition group-hover:translate-x-1 motion-reduce:group-hover:translate-x-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- ¿Qué querés estudiar? (cursos vigentes de HU02) --}}
    <section aria-labelledby="titulo-cursos" class="mb-14">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="etiqueta">Oferta educativa {{ $anio }}</p>
                <h2 id="titulo-cursos" class="m-0 font-titulos text-3xl font-bold tracking-[-0.02em] text-navy-900 md:text-4xl">¿Qué querés estudiar?</h2>
            </div>
            <a href="{{ route('oferta') }}" class="boton boton-secundario">
                Ver toda la oferta por sede
                <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </a>
        </div>

        @if ($cursos->isEmpty())
            <p class="text-texto-suave">Todavía no hay cursos con inscripción abierta.</p>
        @else
            {{-- #156: hasta 4 cursos: 1 por fila en el celular, 2 en tableta y 4 en pantallas grandes (sin una tarjeta sola) --}}
            <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($cursos as $curso)
                    <x-oferta.tarjeta :curso="$curso" />
                @endforeach
            </div>
        @endif

        @if ($terminalidad->isNotEmpty())
            <div class="tarjeta mt-5 flex flex-col gap-3 p-5 md:flex-row md:items-center md:gap-5 md:p-6">
                <span class="chip chip-exito self-start md:self-center">Terminalidad primaria para adultos</span>
                <p class="m-0 text-texto-suave md:flex-1">{{ $terminalidad->implode(' · ') }}</p>
                <a href="{{ route('oferta') }}" class="boton boton-secundario">Ver sedes y horarios</a>
            </div>
        @endif
    </section>

    {{--
        #156: geolocalización a la vista desde el Inicio: mapa de sedes y «Usar mi ubicación».
        En el celular primero el texto y el botón, abajo el mapa; en pantallas grandes, uno al lado del otro.
    --}}
    @if ($conMapa)
        <section id="sede-cercana" aria-labelledby="titulo-cercana"
                 class="mb-14 grid scroll-mt-6 overflow-hidden rounded-3xl bg-navy-900 text-white lg:grid-cols-[minmax(0,1fr)_minmax(0,1.35fr)]">
            <div class="flex flex-col gap-4 p-6 md:p-10">
                <p class="etiqueta m-0 text-primario-suave">Sedes cerca de tu barrio</p>
                <h2 id="titulo-cercana" class="m-0 font-titulos text-3xl font-bold tracking-[-0.02em] text-white md:text-4xl">¿Qué sede te queda más cerca?</h2>
                <p class="m-0 text-primario-suave">
                    Tocá el botón y te mostramos en el mapa la sede o el anexo más cercano a donde estás.
                    Usamos tu ubicación solo para calcular la distancia: no la guardamos.
                </p>
                <button type="button" id="inicio-ubicacion" hidden
                        class="boton boton-principal w-full bg-white text-primario hover:bg-primario-claro hover:text-primario sm:w-auto sm:self-start">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.1-7-11.5A7 7 0 0 1 19 9.5C19 14.9 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
                    Usar mi ubicación
                </button>
                <div id="inicio-resultado" role="status" aria-live="polite" class="text-white empty:hidden"></div>
                <a href="{{ $urlSedes }}" class="mt-auto font-bold text-white underline underline-offset-4">Ver todas las sedes o buscar por dirección</a>
                <noscript><p class="m-0 text-primario-suave">Para ver el mapa hace falta JavaScript.</p></noscript>
            </div>
            <div id="mapa-inicio" class="z-0 h-80 w-full bg-primario-claro text-texto sm:h-96 lg:h-full lg:min-h-[26rem]"
                 role="region" aria-label="Mapa de sedes y anexos"
                 data-url-datos="{{ route('sedes.datos') }}"
                 data-url-cercanas="{{ route('sedes.cercanas') }}"
                 data-url-oferta="{{ route('oferta') }}"></div>
        </section>
    @endif

    {{-- Últimas noticias --}}
    <section aria-labelledby="titulo-noticias" class="mb-14">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="etiqueta">Actualidad</p>
                <h2 id="titulo-noticias" class="m-0 font-titulos text-3xl font-bold tracking-[-0.02em] text-navy-900 md:text-4xl">Últimas noticias</h2>
            </div>
            <a href="{{ route('noticias.index') }}" class="boton boton-secundario">
                Ver todas las noticias
                <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </a>
        </div>

        @if ($noticias->isEmpty())
            <p class="text-texto-suave">Todavía no hay noticias publicadas.</p>
        @else
            <div class="grid gap-5 md:grid-cols-3">
                @foreach ($noticias as $noticia)
                    <x-noticias.tarjeta :noticia="$noticia" />
                @endforeach
            </div>
        @endif
    </section>

    {{-- Franja «Preinscribite en línea»: lleva a la oferta, donde cada curso tiene su botón de preinscripción (HU04) --}}
    <section aria-labelledby="titulo-preinscripcion" class="relative overflow-hidden rounded-3xl bg-primario px-6 py-10 text-white md:flex md:items-center md:justify-between md:gap-8 md:px-12">
        <span class="absolute -top-32 -right-24 size-96 rounded-full border border-white/10" aria-hidden="true"></span>
        <div class="relative">
            <p class="etiqueta text-[#C9D6F2]">Preinscripción {{ $anio }}</p>
            <h2 id="titulo-preinscripcion" class="m-0 mb-3 font-titulos text-3xl font-bold tracking-[-0.02em] text-white md:text-4xl">Preinscribite en línea</h2>
            <p class="m-0 max-w-2xl text-lg text-[#DCE3F5]">Elegí curso, sede y turno. Al terminar te damos un código de seguimiento y, si no hay cupo, quedás en la lista de espera por orden de llegada.</p>
        </div>
        <a href="{{ route('oferta') }}" class="boton boton-principal relative mt-6 shrink-0 bg-white text-navy-900 hover:bg-primario-claro hover:text-navy-900 md:mt-0">
            Empezar preinscripción
            <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
        </a>
    </section>
@endsection
