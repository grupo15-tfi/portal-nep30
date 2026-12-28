{{-- #200: paginado de Observaciones (Auditor y Administrador). Recibe $lista --}}
@if ($lista->hasPages())
    <nav aria-label="Páginas de observaciones" class="flex items-center justify-between gap-4">
        <button type="button" wire:click="previousPage" @disabled($lista->onFirstPage())>« Anterior</button>
        <span>Página {{ $lista->currentPage() }} de {{ $lista->lastPage() }}</span>
        <button type="button" wire:click="nextPage" @disabled(! $lista->hasMorePages())>Siguiente »</button>
    </nav>
@endif
