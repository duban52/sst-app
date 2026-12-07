@extends('layouts.app')
@section('titulo', 'Formatos')
@section('contenido')
<div class="space-y-4">
    <h1 class="text-xl font-bold">Formatos</h1>
    <p class="text-sm text-gray-600">Ajusta las preguntas de cada formato a tu empresa. Cada cambio crea una nueva versión; lo ya diligenciado conserva la versión con que se llenó.</p>
    <details class="card">
        <summary class="cursor-pointer font-medium text-marca-600">+ Crear una inspección nueva</summary>
        <form method="POST" action="{{ route('plantillas.store') }}" class="mt-3 grid gap-2 sm:grid-cols-3">@csrf
            <input name="nombre" required maxlength="150" class="campo sm:col-span-2" placeholder="Nombre, p. ej. Inspección de herramientas">
            <input name="codigo" maxlength="30" class="campo" placeholder="Código (opcional)">
            <button class="btn btn-primario sm:col-span-3">Crear y editar</button>
        </form>
    </details>
    @foreach($plantillas as $p)
        <a href="{{ route('plantillas.edit', $p) }}" class="card flex items-center justify-between hover:ring-marca-600">
            <div>
                <p class="font-medium">{{ $p->nombre }}</p>
                <p class="text-xs text-gray-500">{{ $p->codigo }} · versión {{ $p->version }} · {{ count(\App\Support\Formato::campos($p->definicion)) }} preguntas</p>
            </div>
            <span class="text-marca-600">Editar →</span>
        </a>
    @endforeach
</div>
@endsection
