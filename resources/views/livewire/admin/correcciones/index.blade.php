<div>
    <h1>Correcciones del día</h1>
    <p>Las notas y las asistencias cargadas <strong>hoy</strong> se pueden corregir hasta las 23:59. Después quedan cerradas y no las cambia nadie. Los profesores solo cargan: las correcciones se hacen acá y quedan en la auditoría.</p>

    @if ($aviso) <p role="status">{{ $aviso }}</p> @endif

    <div class="mb-4">
        <label for="cursoId">Curso</label>
        <select id="cursoId" wire:model.live="cursoId">
            <option value="">Todos los cursos</option>
            @foreach ($cursos as $id => $nombre)
                <option value="{{ $id }}">{{ $nombre }}</option>
            @endforeach
        </select>
    </div>

    <section aria-labelledby="titulo-notas-hoy" class="mb-8">
        <h2 id="titulo-notas-hoy">Notas cargadas hoy</h2>
        @if ($notas->isEmpty())
            <p>Hoy no se cargaron notas{{ $cursoId !== '' ? ' en este curso' : '' }}.</p>
        @else
            <table class="tabla-apilada">
                <caption class="sr-only">Notas cargadas hoy</caption>
                <thead><tr><th>Alumno</th><th>Curso y materia</th><th>Nota</th><th>Cargó</th><th><span class="sr-only">Acciones</span></th></tr></thead>
                <tbody>
                    @foreach ($notas as $ev)
                        @php $im = $ev->inscripcionMateria; @endphp
                        <tr wire:key="nota-{{ $ev->id }}">
                            <td>{{ $im->inscripcion->alumno->nombreCompleto() }}</td>
                            <td data-etiqueta="Curso y materia">{{ $im->inscripcion->curso->planEstudio->nombre }} · {{ $im->materia->nombre }}</td>
                            <td data-etiqueta="Nota">{{ $tipos[$ev->tipo] ?? $ev->tipo }}: <strong>{{ rtrim(rtrim(number_format((float) $ev->nota, 2, ',', '.'), '0'), ',') }}</strong> · {{ $ev->fecha->format('d/m/Y') }}</td>
                            <td data-etiqueta="Cargó">{{ $ev->cargadaPor?->nombreCompleto() ?? '—' }} · {{ $ev->created_at->format('H:i') }}</td>
                            <td><button type="button" wire:click="corregirNota({{ $ev->id }})">Corregir<span class="sr-only"> la nota de {{ $im->inscripcion->alumno->nombreCompleto() }}</span></button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section aria-labelledby="titulo-asistencias-hoy">
        <h2 id="titulo-asistencias-hoy">Asistencias cargadas hoy</h2>
        @if ($asistencias->isEmpty())
            <p>Hoy no se cargaron asistencias{{ $cursoId !== '' ? ' en este curso' : '' }}.</p>
        @else
            <table class="tabla-apilada">
                <caption class="sr-only">Asistencias cargadas hoy</caption>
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
        @endif
    </section>

    @if ($corrigiendo)
        <x-ventana id="titulo-correccion" :titulo="$corrigiendo === 'nota' ? 'Corregir nota' : 'Corregir asistencia'" cerrar="cerrar">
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
                    <div>
                        <label for="fecha">Fecha *</label>
                        <input id="fecha" type="date" wire:model="fecha" max="{{ today()->format('Y-m-d') }}">
                        @error('fecha') <p role="alert">{{ $message }}</p> @enderror
                    </div>
                    @error('inscripcion_materia_id') <p role="alert">{{ $message }}</p> @enderror
                @else
                    <fieldset>
                        <legend>Estado</legend>
                        @foreach ($estados as $valor => $texto)
                            <label class="font-normal"><input type="radio" name="estado" value="{{ $valor }}" wire:model="estado"> {{ $texto }}</label>
                        @endforeach
                        @error('estado') <p role="alert">{{ $message }}</p> @enderror
                    </fieldset>
                @endif

                <div class="flex gap-2">
                    <button type="submit" wire:loading.attr="disabled" wire:target="guardar">
                        <span wire:loading.remove wire:target="guardar">Guardar corrección</span>
                        <span wire:loading wire:target="guardar">Guardando…</span>
                    </button>
                    <button type="button" wire:click="cerrar">Cancelar</button>
                </div>
            </form>
        </x-ventana>
    @endif
</div>
