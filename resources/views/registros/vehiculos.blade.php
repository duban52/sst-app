@extends('layouts.app')
@section('titulo', 'Preoperacional')
@section('contenido')
<div class="mx-auto max-w-2xl space-y-4">
    <div class="flex items-center justify-between gap-2">
        <h1 class="text-xl font-bold">¿Qué vehículo vas a usar?</h1>
        <a href="{{ route('registros.index', 'preop') }}" class="btn btn-sec shrink-0 whitespace-nowrap">Ver historial</a>
    </div>
    <div class="grid gap-2 sm:grid-cols-2">
        @forelse($vehiculos as $v)
            <a href="{{ route('registros.create', ['clave' => \App\Models\Plantilla::PREOP[$v->tipo], 'vehiculo' => $v->id]) }}"
               class="card flex items-center justify-between hover:ring-marca-600 {{ $v->conductor_id === $tid ? 'ring-2 ring-marca-600' : '' }}">
                <div>
                    <p class="text-xl font-bold tracking-wider">{{ $v->placa }}</p>
                    <p class="text-sm text-gray-600">{{ \App\Models\Vehiculo::TIPOS[$v->tipo] }} · {{ $v->marca }} {{ $v->linea }}</p>
                    @if($v->conductor_id === $tid)<p class="text-xs font-medium text-marca-600">Asignado a ti</p>@endif
                </div>
                <div class="text-right">
                    @if(in_array($v->id, $hechosHoy))<span class="chip bg-green-100 text-green-800">Hecho hoy</span>@endif
                    @if($v->documentosVencidos())<span class="chip bg-red-100 text-red-800">Docs vencidos</span>@endif
                </div>
            </a>
        @empty
            <p class="card text-gray-500">No hay vehículos registrados. Pide al administrador SST que los registre.</p>
        @endforelse
    </div>
</div>
@endsection
