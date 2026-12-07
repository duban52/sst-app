@extends('layouts.app')
@section('titulo', 'Queja de convivencia')
@section('contenido')
<form method="POST" action="{{ route('quejas.store') }}" class="mx-auto max-w-xl space-y-4">
    @csrf
    <h1 class="text-xl font-bold">Queja al comité de convivencia</h1>
    <p class="text-sm text-gray-600">Para situaciones de posible acoso laboral (Ley 1010 de 2006). Solo la leen los miembros del comité de convivencia; ni SST ni la gerencia tienen acceso.</p>
    <div class="card space-y-3">
        @include('partials.input', ['n' => 'involucrados', 'l' => 'Personas involucradas', 'v' => null, 'req' => true])
        <div><label class="etiqueta" for="descripcion">¿Qué pasó? Hechos, fechas y lugares</label>
            <textarea id="descripcion" name="descripcion" rows="6" required class="campo">{{ old('descripcion') }}</textarea>
            @error('descripcion')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="anonima" value="1" class="h-5 w-5 rounded"> Enviar sin mi nombre</label>
        <p class="text-xs text-gray-500">Una queja anónima es más difícil de tramitar: el comité no podrá citarte para escucharte.</p>
    </div>
    <button class="btn btn-primario w-full">Enviar</button>
</form>
@endsection
