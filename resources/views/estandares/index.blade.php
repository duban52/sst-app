@extends('layouts.app')
@section('titulo', 'Estándares mínimos')
@section('contenido')
<div class="space-y-4">
    <h1 class="text-xl font-bold">Estándares mínimos (Res. 0312 de 2019)</h1>

    @if($gestiona && !$historial->contains('estado', 'en_curso'))
        <form method="POST" action="{{ route('estandares.store') }}" class="card space-y-3">
            @csrf
            <h2 class="font-semibold">Nueva autoevaluación</h2>
            <div class="grid grid-cols-3 gap-3">
                @include('partials.input', ['n' => 'anio', 'l' => 'Año', 'v' => now()->year, 't' => 'number', 'req' => true])
                @include('partials.input', ['n' => 'trabajadores', 'l' => 'Trabajadores', 'v' => $trabajadores, 't' => 'number', 'req' => true])
                @include('partials.input', ['n' => 'clase_riesgo', 'l' => 'Clase de riesgo', 'v' => $empresa->clase_riesgo, 't' => 'number', 'req' => true])
            </div>
            <p class="text-xs text-gray-500">Con estos datos aplican <strong>{{ $sugeridos }} estándares</strong> (hasta 10 trabajadores y riesgo I a III: 7; de 11 a 50 y riesgo I a III: 21; más de 50 o riesgo IV y V: 60). Incluye contratistas y trabajadores en misión si los hay.</p>
            <button class="btn btn-primario">Empezar autoevaluación</button>
        </form>
    @endif

    <section class="card divide-y divide-gray-100 p-0">
        <h2 class="px-4 pt-3 font-semibold">Historial</h2>
        @forelse($historial as $a)
            @php [$v, $color] = $a->valoracion(); @endphp
            <a href="{{ route('estandares.show', $a) }}" class="flex items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-gray-50">
                <div><p class="font-medium">{{ $a->anio }} · {{ $a->estandares }} estándares</p>
                    <p class="text-xs text-gray-500">{{ $a->estado === 'cerrada' ? 'Cerrada el '.$a->cerrada_at->format('d/m/Y') : 'En curso' }} · {{ $a->user->name }}</p></div>
                <div class="text-right"><p class="text-lg font-bold">{{ number_format($a->puntaje, 1, ',', '.') }}%</p>
                    <span class="chip {{ ['red' => 'bg-red-100 text-red-800', 'amber' => 'bg-amber-100 text-amber-800', 'green' => 'bg-green-100 text-green-800'][$color] }}">{{ $v }}</span></div>
            </a>
        @empty
            <p class="p-4 text-sm text-gray-500">Aún no hay autoevaluaciones.</p>
        @endforelse
    </section>
</div>
@endsection
