@extends('layouts.app')
@section('titulo', $titulo)
@section('contenido')
@php $u = auth()->user(); @endphp
<div class="space-y-4">
    <div class="flex items-center justify-between gap-2">
        <h1 class="text-xl font-bold">{{ $titulo }}</h1>
        @if($u->esRol('operativo', 'supervisor', 'admin_sst', 'gerencia', 'gestion_humana'))
            @if($lista === 'preop')
                <a class="btn btn-primario" href="{{ route('preop.elegir') }}">+ Nuevo</a>
            @elseif($formatos->count() === 1)
                <a class="btn btn-primario" href="{{ route('registros.create', $formatos->first()->clave) }}">+ Nuevo</a>
            @endif
        @endif
    </div>
    @if($lista !== 'preop' && $formatos->count() > 1 && $u->esRol('operativo', 'supervisor', 'admin_sst', 'gerencia'))
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach($formatos as $f)
                <a href="{{ route('registros.create', $f->clave) }}" class="card flex items-center justify-between text-sm font-medium hover:ring-marca-600">{{ $f->nombre }}<span class="shrink-0 whitespace-nowrap text-marca-600">+ Nueva</span></a>
            @endforeach
        </div>
    @endif
    @include('partials.exportar', ['excel' => route('registros.exportar', [$lista, 'excel'] + request()->query()), 'pdf' => route('registros.exportar', [$lista, 'pdf'] + request()->query())])
    <form class="flex gap-2 text-sm">
        <select name="estado" class="campo" onchange="this.form.submit()">
            <option value="">Todos los estados</option>
            @foreach(\App\Models\Registro::ESTADOS as $k => $l)<option value="{{ $k }}" @selected(request('estado') === $k)>{{ $l }}</option>@endforeach
        </select>
        @if($lista === 'capacitaciones')
            <select name="categoria" class="campo" onchange="this.form.submit()" aria-label="Categoría">
                <option value="">SST y PESV</option>
                @foreach(\App\Support\PlantillasBase::CATEGORIAS_FORMACION as $cat)<option value="{{ $cat }}" @selected(request('categoria') === $cat)>{{ $cat }}</option>@endforeach
            </select>
        @endif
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
                        @if($r->vehiculo){{ $r->vehiculo->placa }} · @endif{{ $r->valor('ubicacion') ?? $r->valor('serial') ?? $r->titulo() }}
                        @if($p = $r->valor('empleado') ?? $r->valor('trabajador'))· {{ $nombres[$p] ?? '' }}@endif
                    </p>
                    <p class="text-xs text-gray-500">No. {{ $r->id }} · {{ $r->created_at->format('d/m/Y g:i a') }} · {{ $r->user->name }}
                        @if($r->diligenciado_at) · sin conexión @endif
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
