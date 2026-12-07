@extends('layouts.app')
@section('titulo', 'Empresas')
@section('contenido')
<div class="space-y-4">
    <div class="flex items-center justify-between"><h1 class="text-xl font-bold">Empresas</h1><a href="{{ route('empresas.create') }}" class="btn btn-primario">+ Nueva empresa</a></div>
    @foreach($empresas as $e)
        <div class="card flex flex-wrap items-center justify-between gap-2">
            <div>
                <p class="font-semibold">{{ $e->nombre }} @unless($e->activo)<span class="chip bg-gray-200">Inactiva</span>@endunless</p>
                <p class="text-xs text-gray-500">NIT {{ $e->nit }} · riesgo {{ $e->clase_riesgo }} · {{ $e->ciudad }}</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('empresas.edit', $e) }}" class="btn btn-sec">Editar</a>
                <form method="POST" action="{{ route('empresas.entrar', $e) }}">@csrf<button class="btn btn-primario" @disabled(session('empresa_id') === $e->id)>{{ session('empresa_id') === $e->id ? 'Activa' : 'Entrar' }}</button></form>
            </div>
        </div>
    @endforeach
</div>
@endsection
