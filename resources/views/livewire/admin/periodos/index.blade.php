<div>
    <div class="flex flex-wrap items-center justify-between gap-4 mb-4">
        <h1>Períodos lectivos</h1>
        <button type="button" wire:click="nuevo" class="bg-primario text-white hover:bg-primario/90">+ Nuevo período</button>
    </div>

    <p>Cada curso pertenece a un período. Para ofrecer cursos de un año nuevo, primero creá su período.</p>
    <p><strong>Ojo al cerrar un período:</strong> todos sus cursos dejan de mostrarse en la oferta del sitio y no reciben más preinscripciones, aunque en Cursos sigan figurando como activos. Además, el período ya no se puede elegir para cursos nuevos. Si lo reabrís, vuelven a aparecer.</p>

    @if (session('ok')) <p role="status">{{ session('ok') }}</p> @endif

    <table>
        <thead>
            <tr>
                <th>Año</th>
                <th>Cuatrimestre</th>
                <th>Inicio</th>
                <th>Fin</th>
                <th>Estado</th>
                <th>Cursos</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($periodos as $periodo)
                <tr wire:key="periodo-{{ $periodo->id }}">
                    <td>{{ $periodo->anio }}</td>
                    <td>{{ $periodo->cuatrimestre ? $periodo->cuatrimestre . '.º cuatrimestre' : 'Anual' }}</td>
                    <td>{{ $periodo->fecha_inicio->format('d/m/Y') }}</td>
                    <td>{{ $periodo->fecha_fin->format('d/m/Y') }}</td>
                    <td>{{ ucfirst($periodo->estado) }}</td>
                    <td>{{ $periodo->cursos_count }}</td>
                    <td>
                        <button type="button" wire:click="editar({{ $periodo->id }})">Editar</button>
                        <button type="button" wire:click="cambiarEstado({{ $periodo->id }})"
                                wire:confirm="{{ $periodo->estado === 'activo'
                                    ? '¿Seguro que querés cerrar el período ' . $periodo->anio . '? Sus ' . $periodo->cursos_count . ' cursos dejan de mostrarse en la oferta del sitio y no reciben más preinscripciones.'
                                    : '¿Seguro que querés reabrir el período ' . $periodo->anio . '? Sus cursos activos vuelven a la oferta del sitio.' }}">
                            {{ $periodo->estado === 'activo' ? 'Cerrar' : 'Reabrir' }}
                        </button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">Todavía no hay períodos cargados. Creá uno para poder cargar cursos.</td></tr>
            @endforelse
        </tbody>
    </table>

    {{-- Alta y edición en la ventana emergente (#73) --}}
    @if ($ventanaAbierta)
        <x-ventana id="titulo-periodo" :titulo="$periodoId ? 'Editar período' : 'Nuevo período'" cerrar="limpiar">
            <form wire:submit="guardar">
                <div>
                    <label for="anio">Año *</label>
                    <input id="anio" type="number" min="2020" max="2100" wire:model="anio">
                    @error('anio') <p role="alert">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="cuatrimestre">Cuatrimestre</label>
                    <select id="cuatrimestre" wire:model="cuatrimestre">
                        <option value="">Anual</option>
                        <option value="1">1.º cuatrimestre</option>
                        <option value="2">2.º cuatrimestre</option>
                    </select>
                    @error('cuatrimestre') <p role="alert">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="fechaInicio">Fecha de inicio *</label>
                    <input id="fechaInicio" type="date" wire:model="fechaInicio">
                    @error('fechaInicio') <p role="alert">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="fechaFin">Fecha de fin *</label>
                    <input id="fechaFin" type="date" wire:model="fechaFin">
                    @error('fechaFin') <p role="alert">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="estado">Estado *</label>
                    <select id="estado" wire:model="estado">
                        <option value="activo">Activo</option>
                        <option value="cerrado">Cerrado</option>
                    </select>
                    @error('estado') <p role="alert">{{ $message }}</p> @enderror
                </div>

                <div class="flex gap-2">
                    <button type="submit" wire:loading.attr="disabled" wire:target="guardar">
                        <span wire:loading.remove wire:target="guardar">{{ $periodoId ? 'Guardar cambios' : 'Crear período' }}</span>
                        <span wire:loading wire:target="guardar">Guardando…</span>
                    </button>
                    <button type="button" wire:click="limpiar">Cancelar</button>
                </div>
            </form>
        </x-ventana>
    @endif
</div>
