@extends('layouts.app')
@section('titulo', 'Acerca de')
@section('contenido')
@php $empresaActual = \App\Models\Empresa::find(\App\Support\Tenant::id()); @endphp
<div class="mx-auto max-w-2xl space-y-4">
    <h1 class="text-xl font-bold">Acerca de</h1>

    <section class="card space-y-3 text-center">
        @if($empresaActual?->logo_path)
            <img src="{{ route('marca.logo', [$empresaActual, 'v' => $empresaActual->updated_at?->timestamp]) }}" class="mx-auto" style="height:4rem;max-width:12rem;object-fit:contain" alt="Logo de {{ $empresaActual->nombre }}">
        @else
            <img src="/icono.svg" class="mx-auto" style="height:4rem;width:4rem" alt="">
        @endif
        <h2 class="text-lg font-semibold text-marca-600">SST Gestión</h2>
        <p class="text-sm text-gray-600">Software para la gestión documental y de procesos del Sistema de Gestión de Seguridad y Salud en el Trabajo (Decreto 1072 de 2015 y Resolución 0312 de 2019).</p>
        @if($empresaActual)
            <p class="text-sm">Licenciado para <b>{{ $empresaActual->nombre }}</b>@if($empresaActual->nit) · NIT {{ $empresaActual->nit }}@endif</p>
        @endif
    </section>

    <section class="card space-y-1 text-center text-sm">
        <h2 class="font-semibold">Créditos</h2>
        <p>Software desarrollado por <b>Duban Restrepo</b>.</p>
        <p>© {{ now()->year }} Duban Restrepo. Todos los derechos reservados.</p>
    </section>
</div>
@endsection
