{{-- #178 y #180: cursos del Auditor, de solo lectura. «Asistencia y notas» usa la misma lista. --}}
<x-layouts.panel :titulo="$modo === 'asistencia' ? 'Asistencia y notas' : 'Cursos'">
    <livewire:auditor.cursos :modo="$modo" />
</x-layouts.panel>
