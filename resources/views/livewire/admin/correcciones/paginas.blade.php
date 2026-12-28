{{-- #177: paginado de cada lista de Correcciones. Recibe $lista y $pagina (notas | asistencias | clases) --}}
@if ($lista->hasPages())
    <nav aria-label="Páginas de {{ $pagina }}" class="flex items-center justify-between gap-4">
        <button type="button" wire:click="previousPage('{{ $pagina }}')" @disabled($lista->onFirstPage())>« Anterior</button>
        <span>Página {{ $lista->currentPage() }} de {{ $lista->lastPage() }}</span>
        <button type="button" wire:click="nextPage('{{ $pagina }}')" @disabled(! $lista->hasMorePages())>Siguiente »</button>
    </nav>
@endif
