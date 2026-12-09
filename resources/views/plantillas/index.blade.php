@extends('layouts.app')
@section('titulo', 'Formatos')
@section('contenido')
<div class="space-y-4">
    <h1 class="text-xl font-bold">Formatos</h1>
    <p class="text-sm text-gray-600">Ajusta las preguntas de cada formato a tu empresa: agrega, quita, cambia textos, opciones y condiciones. Cada formato arranca con el estándar
        y se puede restaurar cuando quieras. Cada cambio crea una nueva versión; lo ya diligenciado conserva la versión con que se llenó, y los reportes y exportaciones a PDF y Excel incluyen las preguntas nuevas.</p>
    @php $base = \App\Support\PlantillasBase::todas(); @endphp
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
                <p class="text-xs text-gray-500">{{ $p->codigo }} · versión {{ $p->version }} · {{ count(\App\Support\Formato::campos($p->definicion)) }} preguntas
                    @if(!isset($base[$p->clave]))<span class="chip bg-blue-50 text-blue-800">Propio de la empresa</span>
                    @elseif($base[$p->clave][2] == $p->definicion && $base[$p->clave][0] === $p->nombre)<span class="chip bg-gray-100 text-gray-600">Estándar</span>
                    @else<span class="chip bg-amber-100 text-amber-800">Personalizado</span>@endif
                </p>
            </div>
            <span class="text-marca-600">Editar →</span>
        </a>
    @endforeach
</div>
@endsection
