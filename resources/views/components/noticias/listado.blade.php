{{--
    Listado de noticias reutilizable (HU01 y la vista previa de HU10).
    Uso: <x-noticias.listado :noticias="$noticias" />
    $noticias puede ser una colección o un paginador.
--}}
@props(['noticias'])

@if ($noticias->isEmpty())
    <p class="text-texto-suave">Todavía no hay noticias publicadas.</p>
@else
    {{-- #156: la misma tarjeta con foto de portada que en el Inicio --}}
    <ul class="m-0 grid list-none gap-6 p-0 md:grid-cols-2 lg:grid-cols-3">
        @foreach ($noticias as $noticia)
            <li class="flex flex-col [&>article]:flex-1">
                <x-noticias.tarjeta :noticia="$noticia" />
            </li>
        @endforeach
    </ul>
@endif
