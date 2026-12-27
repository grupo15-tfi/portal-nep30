@props(['cuantas', 'ruta', 'singular', 'plural'])
{{--
    #200: campanita de la barra superior. El número viene de App\Queries\CampanitaDeObservaciones; en la
    pantalla de Observaciones se actualiza al responder o al leer (evento observaciones-total).
    Con cero no se muestra el número; con más de 99, «99+».
--}}
<a href="{{ route($ruta) }}" data-campanita x-data="{ n: {{ $cuantas }} }" x-on:observaciones-total.window="n = $event.detail.total"
   class="relative inline-flex size-11 shrink-0 items-center justify-center rounded-[10px] text-white no-underline hover:bg-white/10 hover:text-white">
    <svg aria-hidden="true" class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0"/></svg>
    <span class="sr-only" x-text="'Observaciones: ' + (n === 0 ? 'nada nuevo' : n + ' ' + (n === 1 ? @js($singular) : @js($plural)))">Observaciones: {{ $cuantas === 0 ? 'nada nuevo' : $cuantas.' '.($cuantas === 1 ? $singular : $plural) }}</span>
    <span aria-hidden="true" x-show="n > 0" x-text="n > 99 ? '99+' : n" @if ($cuantas === 0) style="display: none" @endif
          class="absolute -right-0.5 -top-0.5 min-w-5 rounded-full bg-white px-1.5 text-center text-xs font-bold leading-5 text-error">{{ $cuantas === 0 ? '' : ($cuantas > 99 ? '99+' : $cuantas) }}</span>
</a>
