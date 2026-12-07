@extends('layouts.app')
@section('titulo', $titulo)
@section('contenido')
@php $u = auth()->user(); @endphp
<div class="space-y-4">
    <div class="flex items-center justify-between gap-2">
        <h1 class="text-xl font-bold">{{ $titulo }}</h1>
        @if($u->esRol('operativo', 'supervisor', 'admin_sst', 'gerencia'))
            <a class="btn btn-primario" href="{{ $lista === 'preop' ? route('preop.elegir') : route('registros.create', $lista) }}">+ Nuevo</a>
        @endif
    </div>
    <form class="flex gap-2 text-sm">
        <select name="estado" class="campo" onchange="this.form.submit()">
            <option value="">Todos los estados</option>
            @foreach(\App\Models\Registro::ESTADOS as $k => $l)<option value="{{ $k }}" @selected(request('estado') === $k)>{{ $l }}</option>@endforeach
        </select>
        @if($lista === 'preop')
            <select name="resultado" class="campo" onchange="this.form.submit()">
                <option value="">Apto y no apto</option>
                <option value="no_apto" @selected(request('resultado') === 'no_apto')>Solo no aptos</option>
            </select>
        @endif
    </form>
    <div class="space-y-2">
        @forelse($registros as $r)
            <a href="{{ route('registros.show', $r) }}" class="card flex items-center justify-between gap-3 hover:ring-marca-600">
                <div class="min-w-0">
                    <p class="truncate font-medium">
                        @if($r->vehiculo){{ $r->vehiculo->placa }} · @endif{{ $r->valor('ubicacion') ?? $r->titulo() }}
                    </p>
                    <p class="text-xs text-gray-500">No. {{ $r->id }} · {{ $r->created_at->format('d/m/Y g:i a') }} · {{ $r->user->name }}
                        @if(!$r->esPreoperacional()) · firmas {{ $r->firmas->whereNotNull('firmado_at')->count() }}/{{ $r->firmas->count() }} @endif</p>
                </div>
                <div class="flex shrink-0 flex-col items-end gap-1">@include('partials.estado', ['r' => $r])</div>
            </a>
        @empty
            <p class="card text-center text-gray-500">Aún no hay registros.</p>
        @endforelse
    </div>
    {{ $registros->links() }}
</div>
@endsection
