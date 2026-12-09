{{-- Colores de la empresa para páginas sueltas (impresión). En el layout principal va lo mismo. --}}
@if($empresa?->tieneMarca())
    @php $p = $empresa->paleta(); @endphp
    <style>:root, :host { --color-marca-50: {{ $p['50'] }}; --color-marca-600: {{ $p['600'] }}; --color-marca-700: {{ $p['700'] }}; }</style>
@endif
