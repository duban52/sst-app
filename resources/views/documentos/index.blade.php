@extends('layouts.app')
@section('titulo', 'Documentos')
@section('contenido')
@php $chips = ['vigente' => 'bg-green-100 text-green-800', 'borrador' => 'bg-amber-100 text-amber-800', 'obsoleto' => 'bg-gray-100 text-gray-700']; @endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold">Documentos del SG-SST</h1>
        <div class="flex gap-2">
            <form><select name="tipo" class="campo" onchange="this.form.submit()" aria-label="Tipo">
                <option value="">Todos los tipos</option>
                @foreach(\App\Models\Documento::TIPOS as $k => $l)<option value="{{ $k }}" @selected(request('tipo') === $k)>{{ $l }}</option>@endforeach
            </select></form>
            @if($gestiona)<a href="{{ route('documentos.create') }}" class="btn btn-primario">+ Documento</a>@endif
        </div>
    </div>

    @if($pendientes->isNotEmpty())
        <section class="card border-l-4 border-amber-500">
            <h2 class="font-semibold">Tienes {{ $pendientes->count() }} {{ $pendientes->count() === 1 ? 'documento' : 'documentos' }} por leer</h2>
            @foreach($pendientes as $d)
                <a href="{{ route('documentos.show', $d) }}" class="block py-1 text-sm text-marca-600 underline">{{ $d->codigo }} · {{ $d->nombre }}</a>
            @endforeach
        </section>
    @endif

    @include('partials.exportar', ['excel' => route('documentos.exportar', ['excel', 'tipo' => request('tipo')]), 'pdf' => route('documentos.exportar', ['pdf', 'tipo' => request('tipo')])])
    <p class="text-right text-xs text-gray-500">El listado maestro incluye cada documento cargado aquí y los {{ \App\Models\Plantilla::count() }} formatos digitales de la app, con su versión vigente.</p>

    <section class="card divide-y divide-gray-100 p-0">
        @forelse($docs as $d)
            <a href="{{ route('documentos.show', $d) }}" class="flex items-start justify-between gap-3 px-4 py-3 text-sm hover:bg-gray-50">
                <div class="min-w-0">
                    <p class="font-medium">{{ $d->nombre }}</p>
                    <p class="text-xs text-gray-500">{{ $d->codigo }} · versión {{ $d->version }} · {{ \App\Models\Documento::TIPOS[$d->tipo] }}@if($d->proceso) · {{ $d->proceso }}@endif</p>
                </div>
                <div class="flex shrink-0 flex-col items-end gap-1">
                    <span class="chip {{ $chips[$d->estado] }}">{{ \App\Models\Documento::ESTADOS[$d->estado] }}</span>
                    @if($d->requiere_lectura && $d->estado === 'vigente')<span class="text-xs {{ in_array($d->id, $leidos) ? 'text-green-700' : 'text-amber-700' }}">{{ in_array($d->id, $leidos) ? '✓ Leído' : 'Por leer' }}</span>@endif
                </div>
            </a>
        @empty
            <p class="p-4 text-sm text-gray-500">Aún no hay documentos publicados.</p>
        @endforelse
    </section>
</div>
@endsection
