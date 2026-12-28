<div>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1>Observaciones</h1>
        <button type="button" wire:click="escribir" class="boton-principal">Nueva observación</button>
    </div>
    <p>Acá registrás lo que encontraste al revisar. La administración lo recibe, lo responde y queda constancia de todo.</p>

    @if ($aviso) <p role="status">{{ $aviso }}</p> @endif

    <div class="mb-4 w-full max-w-56">
        <label for="estado">Estado</label>
        <select id="estado" wire:model.live="estado">
            <option value="">Todas</option>
            @foreach (\App\Models\Observacion::ESTADOS as $valor => $texto)
                <option value="{{ $valor }}">{{ $texto }}</option>
            @endforeach
        </select>
    </div>

    @if ($observaciones->isEmpty())
        <p>{{ $estado === '' ? 'Todavía no registraste observaciones.' : 'No hay observaciones con ese estado.' }}</p>
    @else
        <table class="tabla-apilada">
            <caption class="sr-only">Tus observaciones</caption>
            <thead><tr><th>Fecha</th><th>Asunto</th><th>Curso</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
            <tbody>
                @foreach ($observaciones as $o)
                    <tr wire:key="obs-{{ $o->id }}">
                        <td data-etiqueta="Fecha">{{ $o->created_at->format('d/m/Y') }}</td>
                        <td data-etiqueta="Asunto" class="break-words">{{ $o->asunto }}</td>
                        <td data-etiqueta="Curso">{{ $o->nombreDelCurso() }}</td>
                        <td data-etiqueta="Estado">
                            <span class="chip {{ $o->estado === 'resuelta' ? 'chip-exito' : 'chip-aviso' }}">{{ \App\Models\Observacion::ESTADOS[$o->estado] }}</span>
                            @if ($o->respuestaNueva()) <strong class="whitespace-nowrap">Respuesta nueva</strong> @endif
                        </td>
                        <td><button type="button" wire:click="ver({{ $o->id }})">Ver<span class="sr-only">: {{ $o->asunto }}</span></button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @include('livewire.admin.observaciones.paginas', ['lista' => $observaciones])
    @endif

    @if ($nueva)
        <x-ventana id="titulo-nueva" titulo="Nueva observación" cerrar="cerrar" ancho="max-w-2xl">
            <form wire:submit="enviar" class="max-w-none" wire:confirm="Una vez enviada no se puede modificar ni borrar. ¿Enviar la observación?">
                @error('observacion') <p role="alert">{{ $message }}</p> @enderror
                <div class="max-w-none">
                    <label for="asunto">Asunto *</label>
                    <input id="asunto" type="text" wire:model="asunto" maxlength="150" placeholder="Ej.: Asistencia sin cargar en Peluquería, turno tarde">
                    @error('asunto') <p role="alert">{{ $message }}</p> @enderror
                </div>
                <div class="max-w-none">
                    <label for="curso_id">Curso (opcional)</label>
                    <select id="curso_id" wire:model="curso_id">
                        <option value="">General</option>
                        @foreach ($cursos as $id => $nombre)
                            <option value="{{ $id }}">{{ $nombre }}</option>
                        @endforeach
                    </select>
                    @error('curso_id') <p role="alert">{{ $message }}</p> @enderror
                </div>
                <div class="max-w-none">
                    <label for="detalle">Detalle *</label>
                    <p id="ayuda-detalle" class="text-sm text-texto-suave">Contá qué encontraste, dónde y en qué fecha, y qué pedís que se revise.</p>
                    <textarea id="detalle" wire:model="detalle" rows="6" maxlength="2000" aria-describedby="ayuda-detalle"></textarea>
                    @error('detalle') <p role="alert">{{ $message }}</p> @enderror
                </div>
                <div class="mt-4 max-w-none sm:max-w-md">
                    <button type="submit" wire:loading.attr="disabled" wire:target="enviar">Enviar</button>
                    <button type="button" wire:click="cerrar">Cancelar</button>
                </div>
            </form>
        </x-ventana>
    @endif

    @if ($abierta)
        <x-ventana id="titulo-observacion" :titulo="$abierta->asunto" cerrar="cerrar" ancho="max-w-2xl">
            @include('livewire.admin.observaciones.detalle', ['o' => $abierta, 'conAutor' => false])
            @if ($abierta->estado === 'pendiente')
                <p class="text-texto-suave">Todavía no la respondieron.</p>
            @endif
            <div class="mt-4 flex justify-end">
                <button type="button" wire:click="cerrar">Cerrar</button>
            </div>
        </x-ventana>
    @endif
</div>
