{{-- #178 y #179: detalle de un curso para el Auditor, de solo lectura --}}
<x-layouts.panel :titulo="$curso->planEstudio->nombre">
    <livewire:auditor.curso-detalle :curso="$curso" />
</x-layouts.panel>
