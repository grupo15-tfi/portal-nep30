<div>
    <h1>Correcciones</h1>
    <p>Los profesores solo cargan: las correcciones se hacen acá y quedan en la auditoría. Lo cargado <strong>hoy</strong> se corrige directamente hasta las 23:59. Lo de <strong>días anteriores</strong> necesita la autorización de la dirección.</p>

    @if ($aviso) <p role="status">{{ $aviso }}</p> @endif

    <div class="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <label for="ver">Cuándo se cargó</label>
            <select id="ver" wire:model.live="ver">
                <option value="hoy">Hoy</option>
                <option value="anteriores">Días anteriores</option>
            </select>
        </div>
        <div>
            <label for="cursoId">Curso</label>
            <select id="cursoId" wire:model.live="cursoId">
                <option value="">Todos los cursos</option>
                @foreach ($cursos as $id => $nombre)
                    <option value="{{ $id }}">{{ $nombre }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="buscar">Alumno o DNI</label>
            <input id="buscar" type="search" wire:model.live.debounce.300ms="buscar" placeholder="Ej.: Pérez">
        </div>
        <div>
            <label for="dia">Fecha de la clase o nota</label>
            <input id="dia" type="date" wire:model.live="dia" max="{{ today()->format('Y-m-d') }}">
        </div>
    </div>

    @if ($faltaFiltrar)
        <p role="status" class="rounded-lg border border-borde bg-primario-claro px-4 py-3">Elegí un curso, buscá un alumno o poné una fecha para ver lo cargado en días anteriores.</p>
    @else
        <section aria-labelledby="titulo-notas" class="mb-8">
            <h2 id="titulo-notas">Notas</h2>
            @if ($notas->isEmpty())
                <p>{{ $ver === 'hoy' ? 'Hoy no se cargaron notas' : 'No hay notas' }}{{ $cursoId !== '' || $buscar !== '' || $dia !== '' ? ' con esos filtros' : '' }}.</p>
            @else
                <table class="tabla-apilada">
                    <caption class="sr-only">Notas</caption>
                    <thead><tr><th>Alumno</th><th>Curso y materia</th><th>Nota</th><th>Cargó</th><th><span class="sr-only">Acciones</span></th></tr></thead>
                    <tbody>
                        @foreach ($notas as $ev)
                            @php $im = $ev->inscripcionMateria; @endphp
                            <tr wire:key="nota-{{ $ev->id }}">
                                <td>{{ $im->inscripcion->alumno->nombreCompleto() }}</td>
                                <td data-etiqueta="Curso y materia">{{ $im->inscripcion->curso->planEstudio->nombre }} · {{ $im->materia->nombre }}</td>
                                <td data-etiqueta="Nota">{{ $tipos[$ev->tipo] ?? $ev->tipo }}: <strong>{{ rtrim(rtrim(number_format((float) $ev->nota, 2, ',', '.'), '0'), ',') }}</strong> · {{ $ev->fecha->format('d/m/Y') }}</td>
                                <td data-etiqueta="Cargó">{{ $ev->cargadaPor?->nombreCompleto() ?? '—' }} · {{ $ev->created_at?->format($ver === 'hoy' ? 'H:i' : 'd/m/Y') ?? '—' }}</td>
                                <td><button type="button" wire:click="corregirNota({{ $ev->id }})">Corregir<span class="sr-only"> la nota de {{ $im->inscripcion->alumno->nombreCompleto() }}</span></button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @include('livewire.admin.correcciones.paginas', ['lista' => $notas, 'pagina' => 'notas'])
            @endif
        </section>

        <section aria-labelledby="titulo-asistencias" class="mb-8">
            <h2 id="titulo-asistencias">Asistencias</h2>
            @if ($asistencias->isEmpty())
                <p>{{ $ver === 'hoy' ? 'Hoy no se cargaron asistencias' : 'No hay asistencias' }}{{ $cursoId !== '' || $buscar !== '' || $dia !== '' ? ' con esos filtros' : '' }}.</p>
            @else
                <table class="tabla-apilada">
                    <caption class="sr-only">Asistencias</caption>
                    <thead><tr><th>Alumno</th><th>Curso y materia</th><th>Clase</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
                    <tbody>
                        @foreach ($asistencias as $a)
                            <tr wire:key="asis-{{ $a->id }}">
                                <td>{{ $a->inscripcion->alumno->nombreCompleto() }}</td>
                                <td data-etiqueta="Curso y materia">{{ $a->inscripcion->curso->planEstudio->nombre }} · {{ $a->clase->cursoProfesor->materia->nombre }}</td>
                                <td data-etiqueta="Clase">{{ $a->clase->fecha->format('d/m/Y') }}</td>
                                <td data-etiqueta="Estado"><strong>{{ $estados[$a->estado] ?? $a->estado }}</strong></td>
                                <td><button type="button" wire:click="corregirAsistencia({{ $a->id }})">Corregir<span class="sr-only"> la asistencia de {{ $a->inscripcion->alumno->nombreCompleto() }}</span></button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @include('livewire.admin.correcciones.paginas', ['lista' => $asistencias, 'pagina' => 'asistencias'])
            @endif
        </section>

        @if ($dia === '')
            <section aria-labelledby="titulo-modulos" class="mb-8">
                <h2 id="titulo-modulos">Módulos cerrados</h2>
                @if ($modulos->isEmpty())
                    <p>{{ $ver === 'hoy' ? 'Hoy no se cerraron módulos' : 'No hay módulos cerrados' }}{{ $cursoId !== '' || $buscar !== '' ? ' con esos filtros' : '' }}.</p>
                @else
                    <table class="tabla-apilada">
                        <caption class="sr-only">Módulos cerrados</caption>
                        <thead><tr><th>Alumno</th><th>Curso y materia</th><th>Nota final</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
                        <tbody>
                            @foreach ($modulos as $im)
                                <tr wire:key="mod-{{ $im->id }}">
                                    <td>{{ $im->inscripcion->alumno->nombreCompleto() }}</td>
                                    <td data-etiqueta="Curso y materia">{{ $im->inscripcion->curso->planEstudio->nombre }} · {{ $im->materia->nombre }}</td>
                                    <td data-etiqueta="Nota final"><strong>{{ \App\Livewire\Profesor\Notas::formatoNota($im->nota_final) }}</strong></td>
                                    <td data-etiqueta="Estado">{{ \App\Livewire\Profesor\Notas::ESTADOS[$im->estado] }}</td>
                                    <td><button type="button" wire:click="reabrirModulo({{ $im->id }})">Reabrir<span class="sr-only"> el módulo de {{ $im->inscripcion->alumno->nombreCompleto() }}</span></button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @include('livewire.admin.correcciones.paginas', ['lista' => $modulos, 'pagina' => 'modulos'])
                @endif
            </section>
        @endif

        {{-- Una clase no es de un alumno: al buscar uno no se muestran --}}
        @if (trim($buscar) === '')
            <section aria-labelledby="titulo-clases">
                <h2 id="titulo-clases">Clases</h2>
                @if ($clases->isEmpty())
                    <p>{{ $ver === 'hoy' ? 'Hoy no se cargaron clases' : 'No hay clases' }}{{ $cursoId !== '' || $dia !== '' ? ' con esos filtros' : '' }}.</p>
                @else
                    <table class="tabla-apilada">
                        <caption class="sr-only">Clases</caption>
                        <thead><tr><th>Fecha</th><th>Curso y materia</th><th>Profesor</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
                        <tbody>
                            @foreach ($clases as $c)
                                <tr wire:key="clase-{{ $c->id }}">
                                    <td>{{ $c->fecha->format('d/m/Y') }}</td>
                                    <td data-etiqueta="Curso y materia">{{ $c->cursoProfesor->curso->planEstudio->nombre }} · {{ $c->cursoProfesor->materia->nombre }}</td>
                                    <td data-etiqueta="Profesor">{{ $c->cursoProfesor->profesor?->nombreCompleto() ?? '—' }}</td>
                                    <td data-etiqueta="Estado"><strong>{{ $estadosClase[$c->estado] ?? $c->estado }}</strong>@if ($c->tema) · {{ $c->tema }}@endif</td>
                                    <td><button type="button" wire:click="corregirClase({{ $c->id }})">Corregir<span class="sr-only"> la clase del {{ $c->fecha->format('d/m/Y') }}</span></button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @include('livewire.admin.correcciones.paginas', ['lista' => $clases, 'pagina' => 'clases'])
                @endif
            </section>
        @endif
    @endif

    @if ($corrigiendo)
        <x-ventana id="titulo-correccion" :titulo="$corrigiendo === 'modulo' ? 'Reabrir módulo' : 'Corregir '.$corrigiendo" cerrar="cerrar">
            <form wire:submit="guardar">
                @error('correccion') <p role="alert">{{ $message }}</p> @enderror

                @if ($corrigiendo === 'nota')
                    <div>
                        <label for="tipo">Tipo *</label>
                        <select id="tipo" wire:model="tipo">
                            @foreach ($tipos as $valor => $texto)
                                <option value="{{ $valor }}">{{ $texto }}</option>
                            @endforeach
                        </select>
                        @error('tipo') <p role="alert">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="nota">Nota *</label>
                        <input id="nota" type="text" inputmode="decimal" wire:model="nota">
                        @error('nota') <p role="alert">{{ $message }}</p> @enderror
                    </div>
                    @error('inscripcion_materia_id') <p role="alert">{{ $message }}</p> @enderror
                @endif

                @if ($corrigiendo === 'modulo')
                    <p>Vuelve a «Cursando» y se borra la nota final. Las demás notas y la asistencia no se tocan. Después, el profesor lo cierra de nuevo.</p>
                @endif

                @if (in_array($corrigiendo, ['nota', 'clase'], true))
                    <div>
                        <label for="fecha">Fecha *</label>
                        <input id="fecha" type="date" wire:model="fecha" max="{{ today()->format('Y-m-d') }}">
                        @error('fecha') <p role="alert">{{ $message }}</p> @enderror
                    </div>
                @endif

                @if ($corrigiendo === 'clase')
                    <div>
                        <label for="tema">Tema (opcional)</label>
                        <input id="tema" type="text" wire:model="tema" maxlength="200">
                        @error('tema') <p role="alert">{{ $message }}</p> @enderror
                    </div>
                @endif

                @if (in_array($corrigiendo, ['asistencia', 'clase'], true))
                    <fieldset>
                        <legend>Estado</legend>
                        @foreach ($corrigiendo === 'clase' ? $estadosClase : $estados as $valor => $texto)
                            <label class="font-normal"><input type="radio" name="estado" value="{{ $valor }}" wire:model="estado"> {{ $texto }}</label>
                        @endforeach
                        @error('estado') <p role="alert">{{ $message }}</p> @enderror
                    </fieldset>
                    @if ($corrigiendo === 'clase')
                        <p class="text-sm text-texto-suave">Una clase suspendida no cuenta para el porcentaje. La asistencia que ya estaba cargada no se borra.</p>
                    @endif
                @endif

                @if ($cerrado)
                    <fieldset class="mt-3 rounded-lg border border-borde bg-primario-claro px-3 py-2">
                        <legend class="px-1 font-semibold">Autorización de la dirección</legend>
                        <p class="text-sm">Se cargó otro día. Estos dos datos quedan en la auditoría.</p>
                        <div>
                            <label for="autorizo">Quién autorizó *</label>
                            <input id="autorizo" type="text" wire:model="autorizo" maxlength="150" placeholder="Nombre, apellido y cargo">
                            @error('autorizo') <p role="alert">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="motivo">Motivo *</label>
                            <textarea id="motivo" wire:model="motivo" rows="2" maxlength="500" placeholder="Ej.: el profesor cargó la nota de otro alumno"></textarea>
                            @error('motivo') <p role="alert">{{ $message }}</p> @enderror
                        </div>
                    </fieldset>
                @endif

                <div class="mt-4 flex gap-2">
                    <button type="submit" wire:loading.attr="disabled" wire:target="guardar">
                        <span wire:loading.remove wire:target="guardar">{{ $corrigiendo === 'modulo' ? 'Reabrir módulo' : 'Guardar corrección' }}</span>
                        <span wire:loading wire:target="guardar">Guardando…</span>
                    </button>
                    <button type="button" wire:click="cerrar">Cancelar</button>
                </div>
            </form>
        </x-ventana>
    @endif
</div>
