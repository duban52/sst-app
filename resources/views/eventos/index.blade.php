@extends('layouts.app')
@section('titulo', 'Incidentes y accidentes')
@section('contenido')
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold">Incidentes y accidentes</h1>
        <a href="{{ route('eventos.create') }}" class="btn btn-peligro">+ Reportar</a>
    </div>
    @include('partials.exportar', ['excel' => route('eventos.exportar', 'excel'), 'pdf' => route('eventos.exportar', 'pdf')])
    <section class="card divide-y divide-gray-100 p-0">
        @forelse($eventos as $e)
            @php
                $pend = $e->estado === 'cerrado' ? ['Cerrado', 'bg-green-100 text-green-800']
                    : ($e->esAccidente() && !$e->furat_at ? ['FURAT '.($e->furatLimite()->isPast() ? 'vencido' : 'hasta '.$e->furatLimite()->format('d/m')), 'bg-red-100 text-red-800']
                    : ($e->tipo !== 'condicion' && !$e->investigado_at ? ['Investigar '.($e->investigacionLimite()->isPast() ? '(vencido)' : 'hasta '.$e->investigacionLimite()->format('d/m')), 'bg-amber-100 text-amber-800']
                    : [\App\Models\Evento::ESTADOS[$e->estado], 'bg-gray-100 text-gray-700']));
            @endphp
            <a href="{{ route('eventos.show', $e) }}" class="flex items-start justify-between gap-3 px-4 py-3 text-sm hover:bg-gray-50">
                <div class="min-w-0">
                    <p class="font-medium">{{ \App\Models\Evento::TIPOS[$e->tipo] }}@if($e->trabajador) · {{ $e->trabajador->nombre }}@endif</p>
                    <p class="text-xs text-gray-500">{{ $e->ocurrido_at->format('d/m/Y g:i a') }} · {{ $e->lugar }}</p>
                </div>
                <span class="chip shrink-0 {{ $pend[1] }}">{{ $pend[0] }}</span>
            </a>
        @empty
            <p class="p-4 text-sm text-gray-500">No hay reportes.</p>
        @endforelse
    </section>
    {{ $eventos->links() }}
</div>
@endsection
