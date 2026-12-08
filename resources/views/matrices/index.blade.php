@extends('layouts.app')
@section('titulo', $def['titulo'])
@section('contenido')
@php $colores = ['red' => 'bg-red-100 text-red-800', 'amber' => 'bg-amber-100 text-amber-800', 'yellow' => 'bg-yellow-100 text-yellow-800', 'green' => 'bg-green-100 text-green-800', 'gray' => 'bg-gray-100 text-gray-700']; @endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold">{{ $def['titulo'] }}</h1>
        <div class="flex gap-2">
            @if($anio)
                <form><input type="number" name="anio" value="{{ $anio }}" min="2000" max="2100" class="campo w-24" onchange="this.form.submit()" aria-label="Año"></form>
            @endif
            @if($puedeEditar)<a href="{{ route('matrices.create', [$tipo, 'anio' => $anio]) }}" class="btn btn-primario">+ {{ ucfirst($def['singular']) }}</a>@endif
        </div>
    </div>
    <p class="text-xs text-gray-500">{{ $def['ayuda'] }}</p>

    <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
        @foreach($resumen as [$l, $v, $nota])
            <div class="card"><p class="text-xs text-gray-500">{{ $l }}</p><p class="text-2xl font-bold">{{ $v }}</p>@if($nota)<p class="text-xs text-gray-500">{{ $nota }}</p>@endif</div>
        @endforeach
    </div>

    @include('partials.exportar', ['excel' => route('matrices.exportar', [$tipo, 'excel', 'anio' => $anio]), 'pdf' => route('matrices.exportar', [$tipo, 'pdf', 'anio' => $anio])])
    @isset($def['extra'])
        <p class="text-right text-sm font-medium">{{ $def['extra'][0] }}</p>
        @include('partials.exportar', ['excel' => route($def['extra'][1], 'excel'), 'pdf' => route($def['extra'][1], 'pdf')])
    @endisset

    <section class="card divide-y divide-gray-100 p-0">
        @forelse($filas as $f)
            @php [$t, $sub, $chip, $color] = $def['tarjeta']($f); @endphp
            <a @if($puedeEditar) href="{{ route('matrices.edit', [$tipo, $f->id]) }}" @endif class="flex items-start justify-between gap-3 px-4 py-3 text-sm {{ $puedeEditar ? 'hover:bg-gray-50' : '' }}">
                <div class="min-w-0"><p class="font-medium">{{ $t }}</p><p class="text-xs text-gray-500">{{ $sub }}</p></div>
                <span class="chip shrink-0 {{ $colores[$color] }}">{{ $chip }}</span>
            </a>
        @empty
            <p class="p-4 text-sm text-gray-500">Aún no hay registros.</p>
        @endforelse
    </section>
</div>
@endsection
