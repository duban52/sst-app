@extends('layouts.app')
@section('titulo', 'Queja de convivencia')
@section('contenido')
<form method="POST" action="{{ route('quejas.store') }}" class="mx-auto max-w-xl space-y-4">
    @csrf
    <h1 class="text-xl font-bold">Queja al comité de convivencia</h1>
    <p class="text-sm text-gray-600">Para situaciones de posible acoso laboral (Ley 1010 de 2006; Res. 3461 de 2025). Solo la leen los miembros del comité de convivencia; ni SST ni la gerencia tienen acceso.</p>
    <div class="card space-y-3">
        @include('partials.input', ['n' => 'involucrados', 'l' => 'Personas involucradas', 'v' => null, 'req' => true])
        <div><label class="etiqueta" for="descripcion">¿Qué pasó? Hechos, fechas y lugares</label>
            <textarea id="descripcion" name="descripcion" rows="6" required class="campo">{{ old('descripcion') }}</textarea>
            @error('descripcion')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
        <p class="text-xs text-gray-500">La queja va con tu nombre para que el comité pueda escucharte; es confidencial. El comité debe darle trámite en 5 días. El acoso sexual y la violencia de género no los tramita este comité: repórtalos a gestión humana o a la gerencia.</p>
    </div>
    <button class="btn btn-primario w-full">Enviar</button>
</form>
@endsection
