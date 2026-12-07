@extends('layouts.app')
@section('titulo', 'Sistema de gestión')
@section('contenido')
<div class="space-y-4">
    <h1 class="text-xl font-bold">Sistema de gestión SST</h1>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach($tarjetas as [$titulo, $url, $valor, $nota])
            <a href="{{ $url }}" class="card block hover:ring-2 hover:ring-marca-600">
                <p class="text-sm text-gray-500">{{ $titulo }}</p>
                <p class="text-2xl font-bold">{{ $valor }}</p>
                <p class="text-xs text-gray-500">{{ $nota }}</p>
            </a>
        @endforeach
    </div>
</div>
@endsection
