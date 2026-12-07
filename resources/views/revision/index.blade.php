@extends('layouts.app')
@section('titulo', 'Revisión por la dirección')
@section('contenido')
@php use App\Support\Indicadores; @endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold">Revisión por la dirección {{ now()->year }}</h1>
        @if($puedeRegistrar)<a href="{{ route('registros.create', 'revision_direccion') }}" class="btn btn-primario">Registrar el acta</a>@endif
    </div>
    <p class="text-xs text-gray-500">Al menos una vez al año la gerencia revisa si el SG-SST funciona y decide qué cambiar (Decreto 1072, 2.2.4.6.31).
        Abajo están los insumos calculados por el sistema; el acta recoge las conclusiones y decisiones, la firma el representante legal y se comunica al COPASST.</p>

    @include('partials.exportar', ['excel' => route('revision.exportar', 'excel'), 'pdf' => route('revision.exportar', 'pdf')])

    <section class="card">
        <h2 class="mb-2 font-semibold">Indicadores acumulados del año</h2>
        <div class="grid grid-cols-2 gap-2 md:grid-cols-3">
            @foreach(Indicadores::NOMBRES as $k => [$nombre])
                <div><p class="text-xs text-gray-500">{{ $nombre }}</p><p class="text-lg font-bold">{{ isset($indicadores[$k]) ? number_format($indicadores[$k], 2, ',', '.') : '—' }}</p></div>
            @endforeach
        </div>
        <a href="{{ route('indicadores.index') }}" class="mt-2 inline-block text-sm text-marca-600">Ver la tendencia mes a mes →</a>
    </section>

    <section class="card divide-y divide-gray-100 p-0">
        <h2 class="px-4 pt-3 pb-2 font-semibold">Estado de cada componente</h2>
        @foreach($tarjetas as [$titulo, $url, $valor, $nota])
            <a href="{{ $url }}" class="flex items-start justify-between gap-3 px-4 py-2.5 text-sm hover:bg-gray-50">
                <div class="min-w-0"><p class="font-medium">{{ $titulo }}</p><p class="text-xs text-gray-500">{{ $nota }}</p></div>
                <span class="shrink-0 font-semibold">{{ $valor }}</span>
            </a>
        @endforeach
    </section>

    <section class="card">
        <h2 class="mb-2 font-semibold">Acciones por origen</h2>
        @forelse($acciones as $origen => $g)
            <p class="flex justify-between text-sm"><span>{{ \App\Models\Accion::ORIGENES[$origen] ?? $origen }}</span>
                <span>{{ $g->where('estado', 'abierta')->count() }} abiertas · {{ $g->where('estado', 'cerrada')->count() }} cerradas</span></p>
        @empty
            <p class="text-sm text-gray-500">No hay acciones registradas.</p>
        @endforelse
    </section>

    <section class="card divide-y divide-gray-100 p-0">
        <h2 class="px-4 pt-3 pb-2 font-semibold">Actas de revisión</h2>
        @forelse($actas as $r)
            <a href="{{ route('registros.show', $r) }}" class="flex justify-between gap-3 px-4 py-2.5 text-sm hover:bg-gray-50">
                <span>{{ $r->valor('periodo') }} · {{ $r->created_at->format('d/m/Y') }}</span><span class="text-gray-500">{{ ucfirst($r->estado) }}</span>
            </a>
        @empty
            <p class="p-4 text-sm text-gray-500">Aún no hay actas.</p>
        @endforelse
    </section>
</div>
@endsection
