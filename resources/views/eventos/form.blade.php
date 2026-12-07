@extends('layouts.app')
@section('titulo', 'Reportar')
@section('contenido')
<form method="POST" action="{{ route('eventos.store') }}" class="mx-auto max-w-xl space-y-4" x-data="{ tipo: '{{ old('tipo', $tipo) }}' }">
    @csrf
    <h1 class="text-xl font-bold">Reportar un evento</h1>
    <p class="text-sm text-gray-600">Si hay un lesionado, primero atiéndelo y llama a la línea de la ARL. Luego reporta aquí: SST recibe el aviso de inmediato.</p>
    <div class="card space-y-3">
        <div>
            <label class="etiqueta" for="tipo">¿Qué pasó?</label>
            <select id="tipo" name="tipo" x-model="tipo" class="campo" required>
                @foreach(\App\Models\Evento::TIPOS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
            </select>
        </div>
        @include('partials.input', ['n' => 'ocurrido_at', 'l' => 'Fecha y hora', 'v' => old('ocurrido_at', now()->format('Y-m-d\TH:i')), 't' => 'datetime-local', 'req' => true])
        <div>
            <label class="etiqueta" for="trabajador_id">Trabajador afectado <span x-show="tipo === 'condicion' || tipo === 'incidente'" class="font-normal text-gray-500">(si aplica)</span></label>
            <select id="trabajador_id" name="trabajador_id" class="campo">
                <option value="">Ninguno</option>
                @foreach($trabajadores as $id => $n)<option value="{{ $id }}" @selected(old('trabajador_id') == $id)>{{ $n }}</option>@endforeach
            </select>
            @error('trabajador_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        @include('partials.input', ['n' => 'lugar', 'l' => 'Lugar exacto', 'v' => null, 'req' => true])
        <div>
            <label class="etiqueta" for="descripcion">Descripción: qué hacía, qué pasó y cómo</label>
            <textarea id="descripcion" name="descripcion" rows="4" required class="campo">{{ old('descripcion') }}</textarea>
            @error('descripcion')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div x-show="tipo !== 'condicion'" class="grid grid-cols-2 gap-3">
            @include('partials.input', ['n' => 'lesion', 'l' => 'Tipo de lesión', 'v' => null])
            @include('partials.input', ['n' => 'parte_cuerpo', 'l' => 'Parte del cuerpo', 'v' => null])
        </div>
        <div><label class="etiqueta" for="testigos">Testigos</label><textarea id="testigos" name="testigos" rows="2" class="campo">{{ old('testigos') }}</textarea></div>
    </div>
    <button class="btn btn-peligro w-full">Enviar reporte</button>
</form>
@endsection
