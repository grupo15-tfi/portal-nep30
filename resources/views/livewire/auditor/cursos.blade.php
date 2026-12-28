@php use App\Livewire\Auditor\CursoDetalle; @endphp
<div>
    <p class="text-texto-suave mb-4">
        @if ($modo === 'asistencia')
            Elegí un curso para ver la asistencia, las notas y las entregas de sus alumnos.
        @else
            Cursos dados de alta, con sus alumnos y profesores.
        @endif
        Esta vista es de solo lectura.
    </p>

    {{-- Filtros en una fila --}}
    <div class="mb-4 flex flex-wrap items-end gap-3" role="search" aria-label="Filtrar cursos">
        <div>
            <label for="buscar" class="block text-sm font-semibold">Carrera</label>
            <input id="buscar" type="search" wire:model.live.debounce.400ms="buscar" placeholder="Buscar por carrera">
        </div>
        <div>
            <label for="sede" class="block text-sm font-semibold">Sede</label>
            <select id="sede" wire:model.live="sede">
                <option value="">Todas</option>
                @foreach ($sedes as $s)
                    <option value="{{ $s->id }}">{{ $s->nombre }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="periodo" class="block text-sm font-semibold">Período</label>
            <select id="periodo" wire:model.live="periodo">
                <option value="">Todos</option>
                @foreach ($periodos as $p)
                    <option value="{{ $p->id }}">{{ $p->anio }}{{ $p->cuatrimestre ? ' · '.$p->cuatrimestre.'.º cuat.' : ' · anual' }}{{ $p->estado === 'cerrado' ? ' (cerrado)' : '' }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="estado" class="block text-sm font-semibold">Estado</label>
            <select id="estado" wire:model.live="estado">
                <option value="">Todos</option>
                <option value="activo">Activo</option>
                <option value="inactivo">Inactivo</option>
                <option value="finalizado">Finalizado</option>
            </select>
        </div>
        <button type="button" wire:click="limpiar">Limpiar</button>
    </div>

    @if ($cursos->isEmpty())
        <p class="rounded-lg border border-borde bg-primario-claro px-4 py-3">No hay cursos con esos filtros.</p>
    @else
        <div class="overflow-x-auto">
            <table class="tabla-apilada">
                <caption class="sr-only">Cursos: carrera, sede, período, horario, alumnos y profesores</caption>
                <thead>
                    <tr>
                        <th scope="col">Carrera</th>
                        <th scope="col">Sede</th>
                        <th scope="col">Período</th>
                        <th scope="col">Turno y horario</th>
                        <th scope="col" class="md:text-right">Alumnos activos</th>
                        <th scope="col" class="md:text-right">Cupo</th>
                        <th scope="col" class="md:text-right">Profesores</th>
                        <th scope="col">Estado</th>
                        <th scope="col"><span class="sr-only">Ver</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($cursos as $c)
                        <tr wire:key="curso-{{ $c->id }}">
                            <td class="font-semibold">{{ $c->planEstudio->nombre }}</td>
                            <td data-etiqueta="Sede">{{ $c->sede->nombre }}</td>
                            <td data-etiqueta="Período">{{ CursoDetalle::periodo($c) }}</td>
                            <td data-etiqueta="Turno y horario">{{ CursoDetalle::horario($c) }}</td>
                            <td data-etiqueta="Alumnos activos" class="tabular-nums md:text-right">{{ (int) $c->inscriptos }}</td>
                            <td data-etiqueta="Cupo" class="tabular-nums md:text-right">{{ $c->cupo }}</td>
                            <td data-etiqueta="Profesores" class="tabular-nums md:text-right">{{ (int) $c->profesores }}</td>
                            <td data-etiqueta="Estado">
                                <span @class(['chip', 'chip-exito' => $c->estado === 'activo', 'chip-aviso' => $c->estado !== 'activo'])>{{ ucfirst($c->estado) }}</span>
                            </td>
                            <td>
                                <a href="{{ route('auditor.cursos.ver', ['curso' => $c->id] + ($destino !== 'personas' ? ['ver' => $destino] : [])) }}"
                                   class="boton boton-secundario px-4 text-sm">Ver<span class="sr-only"> {{ $c->planEstudio->nombre }}, {{ $c->sede->nombre }}, turno {{ $c->turno }}</span></a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="text-sm text-texto-suave">{{ $cursos->count() }} {{ $cursos->count() === 1 ? 'curso' : 'cursos' }}.</p>
    @endif
</div>
