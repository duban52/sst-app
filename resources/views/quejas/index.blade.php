@extends('layouts.app')
@section('titulo', 'Quejas de convivencia')
@section('contenido')
<div class="space-y-4">
    <h1 class="text-xl font-bold">Quejas de convivencia (confidencial)</h1>
    @include('partials.exportar', ['excel' => route('quejas.exportar', 'excel'), 'pdf' => route('quejas.exportar', 'pdf')])
    @forelse($quejas as $q)
        <section class="card space-y-2 text-sm">
            <p class="text-xs text-gray-500">No. {{ $q->id }} · {{ $q->created_at->format('d/m/Y') }} · {{ $q->user?->name }}
                @if($q->estado !== 'cerrada') · <span class="{{ ($q->estado === 'recibida' ? $q->tramiteLimite() : $q->procedimientoLimite())->isPast() ? 'text-red-700' : 'text-amber-700' }}">{{ $q->estado === 'recibida' ? 'dar trámite hasta '.$q->tramiteLimite()->format('d/m/Y') : 'terminar hasta '.$q->procedimientoLimite()->format('d/m/Y') }}</span>@endif</p>
            <p><strong>Involucrados:</strong> {{ $q->involucrados }}</p>
            <p>{{ $q->descripcion }}</p>
            <form method="POST" action="{{ route('quejas.update', $q) }}" class="space-y-2">
                @csrf @method('PUT')
                <textarea name="seguimiento" rows="2" class="campo" placeholder="Seguimiento: citaciones, compromisos, cierre" aria-label="Seguimiento">{{ $q->seguimiento }}</textarea>
                <div class="flex gap-2">
                    <select name="estado" class="campo" aria-label="Estado">@foreach(\App\Models\Queja::ESTADOS as $k => $l)<option value="{{ $k }}" @selected($q->estado === $k)>{{ $l }}</option>@endforeach</select>
                    <button class="btn btn-primario">Guardar</button>
                </div>
            </form>
        </section>
    @empty
        <p class="card text-sm text-gray-500">No hay quejas.</p>
    @endforelse
</div>
@endsection
