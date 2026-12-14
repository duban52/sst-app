@extends('layouts.app')
@section('titulo', 'Trabajadores')
@section('contenido')
<div class="space-y-4">
    <div class="flex items-center justify-between"><h1 class="text-xl font-bold">Trabajadores y usuarios</h1><a href="{{ route('trabajadores.create') }}" class="btn btn-primario">+ Nuevo</a></div>
    @include('partials.exportar', ['excel' => route('exportar.trabajadores', 'excel'), 'pdf' => route('exportar.trabajadores', 'pdf')])
    <form><input type="search" name="q" value="{{ $q }}" placeholder="Buscar por nombre, cédula o cargo" class="campo"></form>
    @if($sinFicha->isNotEmpty())
        <section class="card space-y-2 ring-amber-300">
            <h2 class="font-semibold">Usuarios sin ficha de trabajador</h2>
            <p class="text-sm text-gray-600">Tienen acceso a la app pero no están en la lista de trabajadores, así que no pueden registrar su firma ni ser elegidos como firmantes. Completa su ficha con la cédula.</p>
            @foreach($sinFicha as $u)
                <div class="flex items-center justify-between gap-2 border-t border-gray-100 pt-2 {{ $u->activo ? '' : 'opacity-60' }}">
                    <div class="min-w-0">
                        <p class="truncate font-medium">{{ $u->name }}</p>
                        <p class="truncate text-xs text-gray-500">{{ $u->email }} · {{ \App\Models\User::ROLES[$u->rol] ?? $u->rol }}</p>
                    </div>
                    <a href="{{ route('trabajadores.create', ['usuario' => $u->id]) }}" class="btn btn-sec shrink-0">Completar ficha</a>
                </div>
            @endforeach
        </section>
    @endif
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
