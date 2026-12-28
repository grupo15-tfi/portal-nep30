@props(['cuantas'])
{{-- #200: observaciones pendientes, al lado de la opción del menú. Con cero no se muestra. --}}
<span x-data="{ n: {{ $cuantas }} }" x-on:observaciones-total.window="n = $event.detail.total" x-show="n > 0" x-text="n > 99 ? '99+' : n"
      @if ($cuantas === 0) style="display: none" @endif aria-hidden="true"
      class="ml-auto min-w-6 rounded-full bg-amber-100 px-2 text-center text-sm font-bold text-amber-700">{{ $cuantas === 0 ? '' : ($cuantas > 99 ? '99+' : $cuantas) }}</span>
