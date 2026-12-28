<div>
    <h1>Observaciones</h1>
    <p>Lo que el Auditor encontró al revisar. Al responder, la observación queda resuelta y se le avisa por correo. Se responde una sola vez y no se puede cambiar.</p>

    @if ($aviso) <p role="status">{{ $aviso }}</p> @endif

    <div class="mb-4 grid gap-4 sm:grid-cols-2">
        <div>
            <label for="estado">Estado</label>
            <select id="estado" wire:model.live="estado">
                <option value="">Todas</option>
                @foreach (\App\Models\Observacion::ESTADOS as $valor => $texto)
                    <option value="{{ $valor }}">{{ $texto }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="cursoId">Curso</label>
            <select id="cursoId" wire:model.live="cursoId">
                <option value="">Todos</option>
                <option value="general">General (sin curso)</option>
                @foreach ($cursos as $id => $nombre)
                    <option value="{{ $id }}">{{ $nombre }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @if ($observaciones->isEmpty())
        <p>{{ $estado === '' && $cursoId === '' ? 'El Auditor todavía no registró observaciones.' : 'No hay observaciones con esos filtros.' }}</p>
    @else
        <table class="tabla-apilada">
            <caption class="sr-only">Observaciones del Auditor</caption>
            <thead><tr><th>Fecha</th><th>Asunto</th><th>Curso</th><th>Estado</th><th><span class="sr-only">Acciones</span></th></tr></thead>
            <tbody>
                @foreach ($observaciones as $o)
                    <tr wire:key="obs-{{ $o->id }}">
                        <td data-etiqueta="Fecha">{{ $o->created_at->format('d/m/Y') }}</td>
                        <td data-etiqueta="Asunto" class="break-words">{{ $o->asunto }}</td>
                        <td data-etiqueta="Curso">{{ $o->nombreDelCurso() }}</td>
                        <td data-etiqueta="Estado"><span class="chip {{ $o->estado === 'resuelta' ? 'chip-exito' : 'chip-aviso' }}">{{ \App\Models\Observacion::ESTADOS[$o->estado] }}</span></td>
                        <td><button type="button" wire:click="ver({{ $o->id }})">{{ $o->estado === 'pendiente' ? 'Responder' : 'Ver' }}<span class="sr-only">: {{ $o->asunto }}</span></button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        @include('livewire.admin.observaciones.paginas', ['lista' => $observaciones])
    @endif

    @if ($abierta)
        <x-ventana id="titulo-observacion" :titulo="$abierta->asunto" cerrar="cerrar" ancho="max-w-2xl">
            @include('livewire.admin.observaciones.detalle', ['o' => $abierta, 'conAutor' => true])
            @error('observacion') <p role="alert">{{ $message }}</p> @enderror

            @if ($abierta->estado === 'pendiente')
                <form wire:submit="responder" class="mt-4 max-w-none">
                    <label for="respuesta">Respuesta *</label>
                    <textarea id="respuesta" wire:model="respuesta" rows="5" maxlength="2000"></textarea>
                    @error('respuesta') <p role="alert">{{ $message }}</p> @enderror
                    <div class="mt-4 max-w-none sm:max-w-md">
                        <button type="submit" wire:loading.attr="disabled" wire:target="responder">Responder y marcar como resuelta</button>
                        <button type="button" wire:click="cerrar">Cancelar</button>
                    </div>
                </form>
            @else
                <div class="mt-4 flex justify-end">
                    <button type="button" wire:click="cerrar">Cerrar</button>
                </div>
            @endif
        </x-ventana>
    @endif
</div>
