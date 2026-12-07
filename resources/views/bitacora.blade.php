@extends('layouts.app')
@section('titulo', 'Bitácora')
@section('contenido')
<div class="space-y-4">
    <h1 class="text-xl font-bold">Bitácora{{ $global ? ' de todas las empresas' : '' }}</h1>
    <p class="text-xs text-gray-500">Registro inmutable de ingresos, cambios, firmas, aprobaciones y descargas. No se puede editar ni borrar.</p>
    <form class="card grid gap-2 sm:grid-cols-4">
        @if($global)<input type="hidden" name="global" value="1">@endif
        <input name="q" value="{{ request('q') }}" placeholder="Acción (p. ej. firma, descargado)" class="campo sm:col-span-2" aria-label="Acción">
        <input type="date" name="desde" value="{{ request('desde') }}" class="campo" aria-label="Desde">
        <input type="date" name="hasta" value="{{ request('hasta') }}" class="campo" aria-label="Hasta">
        <button class="btn btn-sec sm:col-span-4">Filtrar</button>
    </form>
    @include('partials.exportar', ['excel' => route('bitacora.exportar', ['excel'] + request()->query()), 'pdf' => route('bitacora.exportar', ['pdf'] + request()->query())])
    <section class="card divide-y divide-gray-100 p-0">
        @forelse($filas as $b)
            <div class="px-4 py-2.5 text-sm">
                <p class="font-medium">{{ str_replace('_', ' ', $b->accion) }}@if($b->modelo) <span class="text-gray-500">· {{ $b->modelo }} #{{ $b->modelo_id }}</span>@endif</p>
                <p class="text-xs text-gray-500">{{ $b->created_at->format('d/m/Y H:i') }} · {{ $b->user?->name ?? 'Sistema' }}@if($global && $b->empresa) · {{ $b->empresa->nombre }}@endif · IP {{ $b->ip }}</p>
            </div>
        @empty
            <p class="p-4 text-sm text-gray-500">Sin movimientos con esos filtros.</p>
        @endforelse
    </section>
    {{ $filas->links() }}
</div>
@endsection
