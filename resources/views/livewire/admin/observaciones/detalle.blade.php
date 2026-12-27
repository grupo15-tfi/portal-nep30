{{-- #200: una observación completa, para el Auditor y el Administrador. Recibe $o y $conAutor.
     {{ }} escapa el texto (si alguien escribe HTML, se ve como texto); whitespace-pre-line respeta los renglones. --}}
<p class="text-sm text-texto-suave">
    {{ $o->created_at->format('d/m/Y H:i') }} · {{ $o->nombreDelCurso() }}@if ($conAutor) · {{ $o->autor->nombreCompleto() }}@endif
</p>
<p class="whitespace-pre-line break-words">{{ $o->detalle }}</p>
@if ($o->estado === 'resuelta')
    <section aria-label="Respuesta" class="rounded-lg border border-borde bg-primario-claro px-4 py-3">
        <p class="mb-1 font-semibold">Respuesta de {{ $o->respondidaPor->nombreCompleto() }} · {{ $o->respondida_en->format('d/m/Y H:i') }}</p>
        <p class="mb-0 whitespace-pre-line break-words">{{ $o->respuesta }}</p>
    </section>
@endif
