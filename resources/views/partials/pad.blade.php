{{-- Requiere estar dentro de x-data="firma" --}}
<input type="hidden" name="firma" x-ref="dato" data-firma>
<canvas x-ref="canvas" class="h-40 w-full touch-none rounded-lg bg-white ring-2 ring-dashed ring-gray-300" aria-label="Espacio para firmar"></canvas>
<div class="mt-1 flex items-center justify-between text-xs text-gray-500">
    <span>Firma con el dedo dentro del recuadro</span>
    <button type="button" class="font-medium text-red-600" @click="limpiar()">Borrar</button>
</div>
