@extends('layouts.app')
@section('titulo', $d->codigo)
@section('contenido')
<div class="mx-auto max-w-2xl space-y-4">
    <div>
        <p class="text-sm text-gray-500">{{ $d->codigo }} · versión {{ $d->version }} · {{ \App\Models\Documento::TIPOS[$d->tipo] }}</p>
        <h1 class="text-xl font-bold">{{ $d->nombre }}</h1>
        <p class="text-sm">Estado: <strong>{{ \App\Models\Documento::ESTADOS[$d->estado] }}</strong>
            @if($d->aprobado_at) · aprobado por {{ $d->aprobador?->name }} el {{ $d->aprobado_at->format('d/m/Y') }}@endif</p>
        @if($d->cambios)<p class="mt-1 text-sm text-gray-600">{{ $d->cambios }}</p>@endif
    </div>

    <div class="flex flex-wrap gap-2">
        <a href="{{ route('documentos.descargar', $d) }}" class="btn btn-sec">⬇ Descargar</a>
        @if($d->estado === 'vigente' && $d->requiere_lectura)
            @if($leido)
                <span class="btn bg-green-50 text-green-800">✓ Leído el {{ $leido->leido_at->format('d/m/Y') }}</span>
            @else
                <form method="POST" action="{{ route('documentos.leer', $d) }}">@csrf<button class="btn btn-ok">Confirmo que lo leí y entendí</button></form>
            @endif
        @endif
        @if($d->estado === 'borrador' && $aprueba)
            <form method="POST" action="{{ route('documentos.aprobar', $d) }}">@csrf<button class="btn btn-primario">Aprobar y publicar</button></form>
            <form method="POST" action="{{ route('documentos.rechazar', $d) }}" onsubmit="return confirm('¿Rechazar esta versión?')">@csrf<button class="btn btn-peligro">Rechazar</button></form>
        @endif
        @if($gestiona && $d->estado === 'vigente')<a href="{{ route('documentos.create', ['codigo' => $d->codigo]) }}" class="btn btn-sec">Nueva versión</a>@endif
    </div>

    @if($veTodo)
        <section class="card">
            <h2 class="mb-2 font-semibold">Control de versiones</h2>
            @foreach($versiones as $v)
                <a href="{{ route('documentos.show', $v) }}" class="flex justify-between border-t border-gray-100 py-2 text-sm {{ $v->id === $d->id ? 'font-semibold' : '' }}">
                    <span>Versión {{ $v->version }} · {{ \App\Models\Documento::ESTADOS[$v->estado] }}</span>
                    <span class="text-gray-500">{{ $v->aprobado_at?->format('d/m/Y') ?? $v->created_at->format('d/m/Y') }}</span>
                </a>
            @endforeach
        </section>

        @if($d->requiere_lectura && $d->estado !== 'borrador')
            <section class="card">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <h2 class="font-semibold">Lecturas: {{ $lecturas->count() }} de {{ $lecturas->count() + $sinLeer->count() }}</h2>
                </div>
                @include('partials.exportar', ['excel' => route('documentos.lecturas', [$d, 'excel']), 'pdf' => route('documentos.lecturas', [$d, 'pdf'])])
                @if($sinLeer->isNotEmpty())<p class="mt-2 text-sm text-amber-700">Faltan: {{ $sinLeer->pluck('name')->implode(', ') }}</p>@endif
                @foreach($lecturas as $l)
                    <p class="flex justify-between border-t border-gray-100 py-1 text-sm"><span>{{ $l->user->name }}</span><span class="text-gray-500">{{ $l->leido_at->format('d/m/Y H:i') }}</span></p>
                @endforeach
            </section>
        @endif
    @endif
</div>
@endsection
