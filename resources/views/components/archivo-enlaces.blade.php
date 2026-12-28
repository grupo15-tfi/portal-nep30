@props(['ver', 'descargar', 'tipo' => null, 'que' => '', 'detalle' => ''])
{{--
    #203: «Ver» (en otra pestaña) y «Descargar» un archivo de tareas.
    «Ver» sale solo si el navegador puede mostrar ese tipo (PDF, JPG, PNG).
    que: lo que se lee en el botón («consigna»). detalle: solo para lectores de pantalla.
--}}
@php($clases = 'boton inline-flex items-center rounded border border-primario px-3 py-1.5 font-semibold text-primario no-underline hover:bg-primario-claro')
@if (isset(\App\Models\Entrega::TIPOS_QUE_SE_VEN[$tipo]))
    <a href="{{ $ver }}" target="_blank" rel="noopener" class="{{ $clases }}">{{ trim("Ver {$que}") }}<span class="sr-only">{{ $detalle }} (se abre en otra pestaña)</span></a>
@endif
<a href="{{ $descargar }}" class="{{ $clases }}">{{ trim("Descargar {$que}") }}<span class="sr-only">{{ $detalle }}</span></a>
