<div>
    <p class="text-texto-suave">Todo lo que se hizo en el campus con usuarios, notas, asistencias, preinscripciones e inscripciones: quién lo hizo, cuándo y qué cambió. Nadie puede editar ni borrar esta información.</p>

    <div class="mb-4 flex flex-wrap items-end gap-4">
        <div class="mb-0 w-full max-w-56">
            <label for="filtro-tabla">Sobre qué</label>
            <select id="filtro-tabla" wire:model.live="tabla">
                <option value="">Todo</option>
                @foreach (\App\Queries\RegistroDeAuditoria::TABLAS as $valor => $texto)
                    <option value="{{ $valor }}">{{ $texto }}</option>
                @endforeach
            </select>
        </div>
        <div class="mb-0 w-full max-w-56">
            <label for="filtro-accion">Tipo de movimiento</label>
            <select id="filtro-accion" wire:model.live="accion">
                <option value="">Todos</option>
                {{-- Solo los que se guardan hoy --}}
                @foreach (['alta', 'modificacion', 'baja'] as $valor)
                    <option value="{{ $valor }}">{{ \App\Queries\RegistroDeAuditoria::ACCIONES[$valor] }}</option>
                @endforeach
            </select>
        </div>
        <div class="mb-0 w-full max-w-xs">
            <label for="filtro-usuario">Usuario (DNI o apellido)</label>
            <input id="filtro-usuario" type="search" wire:model.live.debounce.300ms="usuario" placeholder="Ej.: 25123456 o Gómez">
        </div>
        <div class="mb-0 w-full max-w-44">
            <label for="filtro-desde">Desde</label>
            <input id="filtro-desde" type="date" wire:model.live="desde">
        </div>
        <div class="mb-0 w-full max-w-44">
            <label for="filtro-hasta">Hasta</label>
            <input id="filtro-hasta" type="date" wire:model.live="hasta">
        </div>
        {{-- #157: siempre visible, para que se sepa que existe y no se mueva la fila --}}
        <button type="button" wire:click="limpiar" @disabled(! $this->hayFiltros())>Limpiar filtros</button>
    </div>

    <p class="text-sm text-texto-suave" role="status">
        {{ $registros->total() }} {{ $registros->total() === 1 ? 'movimiento' : 'movimientos' }}{{ $this->hayFiltros() ? ' con esos filtros' : '' }}.
    </p>

    {{-- En el celular cada fila se ve como tarjeta (tabla-apilada en app.css) --}}
    <div class="overflow-x-auto">
        <table class="tabla-apilada">
            <thead>
                <tr>
                    <th>Fecha y hora</th>
                    <th>Quién</th>
                    <th>Qué pasó</th>
                    <th>Detalle</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($registros as $r)
                    @php($t = $textos[$r['id']])
                    <tr wire:key="auditoria-{{ $r['id'] }}">
                        <td data-etiqueta="Fecha y hora">{{ $r['fecha']->format('d/m/Y H:i') }}</td>
                        <td data-etiqueta="Quién">{{ $t['quien'] }}</td>
                        <td data-etiqueta="Qué pasó">
                            <div>
                                {{-- El color acompaña al título; no es la única señal --}}
                                <span @class([
                                    'accion inline-block rounded-full px-2.5 py-0.5 text-sm font-semibold',
                                    'accion-'.$r['accion'],
                                    'bg-exito-claro text-exito' => $r['accion'] === 'alta',
                                    'bg-primario-claro text-primario' => ! in_array($r['accion'], ['alta', 'baja', 'login_fallido'], true),
                                    'bg-error-claro text-error' => in_array($r['accion'], ['baja', 'login_fallido'], true),
                                ])>{{ $t['titulo'] }}</span>
                                <p class="mt-1 mb-0">{{ $t['frase'] }}</p>
                            </div>
                        </td>
                        <td data-etiqueta="Detalle">
                            <button type="button" wire:click="verDetalle({{ $r['id'] }})" class="whitespace-nowrap">
                                Ver detalle<span class="sr-only">: {{ $t['titulo'] }}, {{ $r['fecha']->format('d/m/Y H:i') }}</span>
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4">No hay movimientos{{ $this->hayFiltros() ? ' con esos filtros' : ' todavía' }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($registros->hasPages())
        <nav aria-label="Páginas de la auditoría" class="flex items-center justify-between gap-4">
            <button type="button" wire:click="previousPage" @disabled($registros->onFirstPage())>« Anterior</button>
            <span>Página {{ $registros->currentPage() }} de {{ $registros->lastPage() }}</span>
            <button type="button" wire:click="nextPage" @disabled(! $registros->hasMorePages())>Siguiente »</button>
        </nav>
    @endif

    {{-- Detalle en la ventana emergente compartida (#73): solo lectura, en lenguaje simple (#205) --}}
    @if ($detalle)
        @php($t = $textos[$detalle['id']])
        <x-ventana id="titulo-detalle" :titulo="$t['titulo']" cerrar="cerrar" ancho="max-w-2xl">
            <p class="mb-4 text-lg">{{ $t['completa'] }}</p>

            @foreach ($t['cambios'] as $c)
                <dl class="mb-4 flex flex-wrap gap-3" wire:key="cambio-{{ $detalle['id'] }}-{{ $loop->index }}">
                    <div class="rounded bg-fondo-suave px-4 py-2">
                        <dt class="text-sm text-texto-suave">{{ $c['que'] }}: era</dt>
                        <dd class="m-0 text-xl font-semibold break-words">{{ $c['era'] }}</dd>
                    </div>
                    <div class="rounded bg-primario-claro px-4 py-2 text-primario">
                        <dt class="text-sm">{{ $c['que'] }}: ahora es</dt>
                        <dd class="m-0 text-xl font-semibold break-words">{{ $c['ahora'] }}</dd>
                    </div>
                </dl>
            @endforeach

            <dl class="m-0">
                @foreach (['Cuándo' => $detalle['fecha']->format('d/m/Y H:i'), 'Quién lo hizo' => $t['quien'], ...$t['datos']] as $etiqueta => $valor)
                    <div class="flex flex-wrap gap-x-4 border-t border-borde py-2">
                        <dt class="w-32 shrink-0 text-texto-suave">{{ $etiqueta }}</dt>
                        <dd class="m-0 min-w-0 flex-1">{{ $valor }}</dd>
                    </div>
                @endforeach
            </dl>

            <details class="mt-2 text-sm text-texto-suave">
                <summary>Datos técnicos</summary>
                <p class="mt-1 mb-0">Movimiento n.º {{ $detalle['id'] }}@if ($detalle['ip']) · Conexión (IP): {{ $detalle['ip'] }}@endif</p>
            </details>

            <div class="mt-4 flex justify-end">
                <button type="button" wire:click="cerrar">Cerrar</button>
            </div>
        </x-ventana>
    @endif
</div>
