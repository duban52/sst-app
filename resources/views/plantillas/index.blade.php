@extends('layouts.app')
@section('titulo', 'Formatos')
@section('contenido')
<div class="space-y-4">
    <h1 class="text-xl font-bold">Formatos</h1>
    <p class="text-sm text-gray-600">Ajusta las preguntas de cada formato a tu empresa. Cada cambio crea una nueva versión; lo ya diligenciado conserva la versión con que se llenó.</p>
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
