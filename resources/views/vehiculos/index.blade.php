@extends('layouts.app')
@section('titulo', 'Vehículos')
@section('contenido')
<div class="space-y-4">
    <div class="flex items-center justify-between">
        <h1 class="text-xl font-bold">Vehículos</h1>
        @if(auth()->user()->esRol('admin_sst'))<a href="{{ route('vehiculos.create') }}" class="btn btn-primario">+ Nuevo</a>@endif
    </div>
    @include('partials.exportar', ['excel' => route('exportar.vehiculos', 'excel'), 'pdf' => route('exportar.vehiculos', 'pdf')])
    <div class="grid gap-2 sm:grid-cols-2">
        @forelse($vehiculos as $v)
            @php $r = $hoy[$v->id] ?? null; @endphp
            <div class="card {{ $v->activo ? '' : 'opacity-60' }}">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xl font-bold tracking-wider">{{ $v->placa }}</p>
                        <p class="text-sm text-gray-600">{{ \App\Models\Vehiculo::TIPOS[$v->tipo] }} · {{ $v->marca }} {{ $v->linea }} {{ $v->modelo }}</p>
                        <p class="text-xs text-gray-500">{{ $v->conductor?->nombre ?? 'Sin conductor asignado' }} · {{ number_format($v->kilometraje, 0, ',', '.') }} km</p>
                    </div>
                    <div class="flex flex-col items-end gap-1">
                        @if($r)
                            <a href="{{ route('registros.show', $r) }}" class="chip {{ $r->resultado === 'no_apto' ? 'bg-red-600 text-white' : 'bg-green-600 text-white' }}">Hoy: {{ $r->resultado === 'no_apto' ? 'NO APTO' : 'APTO' }}</a>
                        @else
                            <span class="chip bg-amber-100 text-amber-800">Sin preoperacional hoy</span>
                        @endif
                        @foreach($v->documentosVencidos() as $d)<span class="chip bg-red-100 text-red-800">{{ $d }} vencido</span>@endforeach
                    </div>
                </div>
                @if(auth()->user()->esRol('admin_sst'))<a href="{{ route('vehiculos.edit', $v) }}" class="mt-2 inline-block text-sm text-marca-600 underline">Editar</a>@endif
            </div>
        @empty
            <p class="card text-gray-500">No hay vehículos registrados.</p>
        @endforelse
    </div>
</div>
@endsection
