@php
    use App\Livewire\Auditor\CursoDetalle;
    use App\Models\Evaluacion;
    $fmt = fn ($n) => $n === null ? '—' : number_format((float) $n, 2, ',', '.');
@endphp
<div>
    <p class="mb-4"><a href="{{ route('auditor.cursos') }}" class="boton boton-volver">Volver a cursos</a></p>

    <p class="text-texto-suave mb-4">
        {{ $curso->sede->nombre }} · {{ CursoDetalle::periodo($curso) }} · {{ CursoDetalle::horario($curso) }}
        · Cupo {{ $curso->cupo }} ·
        <span @class(['chip', 'chip-exito' => $curso->estado === 'activo', 'chip-aviso' => $curso->estado !== 'activo'])>{{ ucfirst($curso->estado) }}</span>
        <br><span class="text-sm">Vista de solo lectura.</span>
    </p>

    {{-- Pestañas: también se puede entrar directo con ?ver=asistencia, notas o entregas --}}
    <nav aria-label="Partes del curso" class="mb-5 flex flex-wrap gap-2">
        @foreach ($pestanas as $clave => $texto)
            <button type="button" wire:click="mostrar('{{ $clave }}')"
                    @if ($ver === $clave) aria-current="page" @endif
                    @class(['boton px-4 text-sm', 'boton-principal' => $ver === $clave, 'boton-secundario' => $ver !== $clave])>{{ $texto }}</button>
        @endforeach
    </nav>

    @if ($ver === 'personas')
        <section aria-labelledby="titulo-alumnos" class="mb-8">
            <h2 id="titulo-alumnos" class="mt-0 mb-3 text-xl font-bold">Alumnos</h2>
            @if ($alumnos->isEmpty())
                <p class="rounded-lg border border-borde bg-primario-claro px-4 py-3">Este curso todavía no tiene alumnos.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="tabla-apilada">
                        <caption class="sr-only">Alumnos del curso con su estado</caption>
                        <thead><tr>
                            <th scope="col">Alumno</th><th scope="col">DNI</th><th scope="col">Inscripción</th>
                            <th scope="col">Estado</th><th scope="col">Baja</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($alumnos as $i)
                                <tr wire:key="insc-{{ $i->id }}">
                                    <td class="font-semibold">{{ $i->alumno->apellido }}, {{ $i->alumno->nombre }}</td>
                                    <td data-etiqueta="DNI" class="tabular-nums">{{ $i->alumno->dni }}</td>
                                    <td data-etiqueta="Inscripción">{{ \Illuminate\Support\Carbon::parse($i->fecha_inscripcion)->format('d/m/Y') }}</td>
                                    <td data-etiqueta="Estado">
                                        <span @class(['chip', 'chip-exito' => $i->estado === 'activa', 'chip-error' => $i->estado === 'baja', 'chip-primario' => $i->estado === 'finalizada'])>{{ ucfirst($i->estado) }}</span>
                                    </td>
                                    <td data-etiqueta="Baja">
                                        @if ($i->estado === 'baja')
                                            {{ \Illuminate\Support\Carbon::parse($i->fecha_baja)->format('d/m/Y') }}{{ $i->motivo_baja ? ': '.$i->motivo_baja : '' }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section aria-labelledby="titulo-profesores">
            <h2 id="titulo-profesores" class="mt-0 mb-3 text-xl font-bold">Profesores</h2>
            @if ($profesores->isEmpty())
                <p class="rounded-lg border border-borde bg-primario-claro px-4 py-3">Todavía no hay profesores asignados a este curso.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="tabla-apilada">
                        <caption class="sr-only">Profesores del curso por materia</caption>
                        <thead><tr><th scope="col">Materia</th><th scope="col">Profesor</th><th scope="col">Estado</th></tr></thead>
                        <tbody>
                            @foreach ($profesores as $cp)
                                @php $activo = $cp->profesor && $cp->profesor->activo && ! $cp->profesor->trashed(); @endphp
                                <tr wire:key="cp-{{ $cp->id }}">
                                    <td class="font-semibold">{{ $cp->materia->nombre }}</td>
                                    <td data-etiqueta="Profesor">{{ $cp->profesor ? $cp->profesor->apellido.', '.$cp->profesor->nombre : '—' }}</td>
                                    <td data-etiqueta="Estado"><span @class(['chip', 'chip-exito' => $activo, 'chip-error' => ! $activo])>{{ $activo ? 'Activo' : 'De baja' }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    @if ($ver === 'asistencia')
        <section aria-labelledby="titulo-asistencia">
            <h2 id="titulo-asistencia" class="mt-0 mb-1 text-xl font-bold">Asistencia por materia y por alumno</h2>
            <p class="text-sm text-texto-suave mb-3">Porcentaje de asistencia de cada alumno activo. El mínimo del plan es {{ $minima }} %. Entre paréntesis, las clases dictadas.</p>
            @if ($alumnos->isEmpty() || $materias->isEmpty())
                <p class="rounded-lg border border-borde bg-primario-claro px-4 py-3">No hay alumnos activos o materias para mostrar.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="tabla-apilada">
                        <caption class="sr-only">Asistencia de cada alumno en cada materia</caption>
                        <thead><tr>
                            <th scope="col">Alumno</th>
                            @foreach ($materias as $m)<th scope="col" class="md:text-right">{{ $m->nombre }}</th>@endforeach
                        </tr></thead>
                        <tbody>
                            @foreach ($alumnos as $i)
                                <tr wire:key="asis-{{ $i->id }}">
                                    <td class="font-semibold">{{ $i->alumno->apellido }}, {{ $i->alumno->nombre }}</td>
                                    @foreach ($materias as $m)
                                        @php $fila = $asistencia->get($i->id)?->get($m->id); $pct = $fila?->porcentaje; @endphp
                                        <td data-etiqueta="{{ $m->nombre }}" class="tabular-nums md:text-right">
                                            @if ($pct === null)
                                                <span class="text-texto-suave">Sin clases</span>
                                            @else
                                                <span @class(['font-semibold', 'text-red-700' => (float) $pct < $minima])>{{ number_format((float) $pct, 1, ',', '.') }} %</span>
                                                <span class="text-sm text-texto-suave">({{ (int) $fila->clases_dictadas }})</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="text-sm text-texto-suave">En rojo, debajo del mínimo de asistencia.</p>
            @endif
        </section>
    @endif

    @if ($ver === 'notas')
        <section aria-labelledby="titulo-notas">
            <h2 id="titulo-notas" class="mt-0 mb-1 text-xl font-bold">Notas por materia y por alumno</h2>
            <p class="text-sm text-texto-suave mb-3">Cada evaluación con su nota, la nota final y el estado del módulo. Se aprueba con {{ $fmt($notaAprobacion) }}.</p>
            @if ($alumnos->isEmpty() || $materias->isEmpty())
                <p class="rounded-lg border border-borde bg-primario-claro px-4 py-3">No hay alumnos activos o materias para mostrar.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="tabla-apilada">
                        <caption class="sr-only">Notas de cada alumno en cada materia</caption>
                        <thead><tr>
                            <th scope="col">Alumno</th>
                            @foreach ($materias as $m)<th scope="col">{{ $m->nombre }}</th>@endforeach
                        </tr></thead>
                        <tbody>
                            @foreach ($alumnos as $i)
                                <tr wire:key="nota-{{ $i->id }}">
                                    <td class="font-semibold">{{ $i->alumno->apellido }}, {{ $i->alumno->nombre }}</td>
                                    @foreach ($materias as $m)
                                        @php $im = $notas->get($i->id)?->get($m->id); @endphp
                                        <td data-etiqueta="{{ $m->nombre }}">
                                            @if (! $im)
                                                —
                                            @else
                                                @forelse ($im->evaluaciones as $ev)
                                                    <span class="block text-sm">{{ Evaluacion::TIPOS[$ev->tipo] ?? $ev->tipo }}: <strong>{{ $fmt($ev->nota) }}</strong> <span class="text-texto-suave">({{ \Illuminate\Support\Carbon::parse($ev->fecha)->format('d/m') }})</span></span>
                                                @empty
                                                    <span class="block text-sm text-texto-suave">Sin notas</span>
                                                @endforelse
                                                <span class="mt-1 block">
                                                    Final: <strong>{{ $fmt($im->nota_final) }}</strong> ·
                                                    <span @class(['chip', 'chip-exito' => $im->estado === 'acreditada', 'chip-aviso' => $im->estado === 'pendiente', 'chip-error' => $im->estado === 'libre', 'chip-primario' => $im->estado === 'cursando'])>{{ ucfirst($im->estado) }}</span>
                                                </span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    @if ($ver === 'entregas')
        <section aria-labelledby="titulo-entregas">
            <h2 id="titulo-entregas" class="mt-0 mb-3 text-xl font-bold">Entregas de tareas</h2>
            @if ($tareas->isEmpty())
                <p class="rounded-lg border border-borde bg-primario-claro px-4 py-3">Este curso todavía no tiene tareas.</p>
            @else
                <div class="mb-4">
                    <label for="tarea" class="block text-sm font-semibold">Tarea</label>
                    <select id="tarea" wire:model.live="tarea">
                        <option value="">Elegí una tarea</option>
                        @foreach ($tareas as $t)
                            <option value="{{ $t->id }}">{{ $t->cursoProfesor->materia->nombre }} · {{ $t->titulo }} (vence {{ $t->fecha_entrega->format('d/m/Y H:i') }})</option>
                        @endforeach
                    </select>
                </div>

                @if ($elegida)
                    <p class="text-sm text-texto-suave">
                        Vence el {{ $elegida->fecha_entrega->format('d/m/Y') }} a las {{ $elegida->fecha_entrega->format('H:i') }}.
                        Entregaron {{ $entregas->whereNotNull('entrega_id')->count() }} de {{ $entregas->count() }}.
                    </p>
                    <div class="overflow-x-auto">
                        <table class="tabla-apilada">
                            <caption class="sr-only">Quién entregó la tarea, cuándo y si fue fuera de término</caption>
                            <thead><tr><th scope="col">Alumno</th><th scope="col">Entrega</th><th scope="col">Estado</th></tr></thead>
                            <tbody>
                                @foreach ($entregas as $e)
                                    <tr wire:key="ent-{{ $e['inscripcion_id'] }}">
                                        <td class="font-semibold">{{ $e['apellido'] }}, {{ $e['nombre'] }}</td>
                                        <td data-etiqueta="Entrega">{{ $e['entrega_id'] ? \Illuminate\Support\Carbon::parse($e['fecha_entrega'])->format('d/m/Y H:i') : '—' }}</td>
                                        <td data-etiqueta="Estado">
                                            @if (! $e['entrega_id'])
                                                <span class="chip chip-error">No entregó</span>
                                            @elseif ($e['fuera_de_termino'])
                                                <span class="chip chip-aviso">Fuera de término</span>
                                            @else
                                                <span class="chip chip-exito">A tiempo</span>
                                            @endif
                                            @if ($e['devuelta']) <span class="chip chip-primario">Devuelta</span> @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif
        </section>
    @endif
</div>
