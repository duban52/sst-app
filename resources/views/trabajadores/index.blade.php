@extends('layouts.app')
@section('titulo', 'Trabajadores')
@section('contenido')
<div class="space-y-4">
    <div class="flex items-center justify-between"><h1 class="text-xl font-bold">Trabajadores y usuarios</h1><a href="{{ route('trabajadores.create') }}" class="btn btn-primario">+ Nuevo</a></div>
    @include('partials.exportar', ['excel' => route('exportar.trabajadores', 'excel'), 'pdf' => route('exportar.trabajadores', 'pdf')])
    <form><input type="search" name="q" value="{{ $q }}" placeholder="Buscar por nombre, cédula o cargo" class="campo"></form>
    <div class="space-y-2">
        @forelse($trabajadores as $t)
            <a href="{{ route('trabajadores.edit', $t) }}" class="card flex items-center justify-between gap-2 hover:ring-marca-600 {{ $t->activo ? '' : 'opacity-60' }}">
                <div class="min-w-0">
                    <p class="truncate font-medium">{{ $t->nombre }}</p>
                    <p class="text-xs text-gray-500">CC {{ $t->cedula }} · {{ $t->cargo }} @if($t->user)· {{ \App\Models\User::ROLES[$t->user->rol] }}@endif</p>
                </div>
                <div class="flex shrink-0 flex-col items-end gap-1">
                    @foreach($t->vencidos() as $doc)<span class="chip bg-red-100 text-red-800">{{ $doc }} vencido</span>@endforeach
                    @if($t->apto_alturas && !$t->impedimentosAlturas())<span class="chip bg-green-100 text-green-800">Alturas</span>@endif
                    @unless($t->user?->activo)<span class="chip bg-gray-100 text-gray-600">Sin acceso</span>@endunless
                </div>
            </a>
        @empty
            <p class="card text-center text-gray-500">No hay trabajadores.</p>
        @endforelse
    </div>
    {{ $trabajadores->links() }}
</div>
@endsection
