{{-- Tip de autocuidado o recordatorio pendiente de confirmar. --}}
@php $pend = auth()->user()->empresa_id ? \App\Support\Mensajes::pendiente(auth()->user()) : null; @endphp
@if($pend)
    <div class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="tip-titulo">
        <form method="POST" action="{{ route('mensajes.leido', $pend) }}" class="w-full max-w-md space-y-3 rounded-2xl bg-white p-5 shadow-xl">
            @csrf
            <p class="text-xs font-semibold uppercase tracking-wide text-marca-600">{{ $pend->mensaje->tipo === 'pausa' ? 'Recordatorio' : 'Recuerda' }}</p>
            <h2 id="tip-titulo" class="text-lg font-bold">{{ $pend->mensaje->titulo }}</h2>
            <p class="text-gray-700">{{ $pend->mensaje->texto }}</p>
            @if($pend->mensaje->politica)<p class="text-xs text-gray-500">{{ $pend->mensaje->politica }}</p>@endif
            <button class="btn btn-primario w-full" autofocus>Entendido</button>
        </form>
    </div>
@endif
