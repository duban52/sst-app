@extends('layouts.app')
@section('titulo', 'Documento')
@section('contenido')
<form method="POST" enctype="multipart/form-data" action="{{ route('documentos.store') }}" class="mx-auto max-w-xl space-y-4">
    @csrf
    <h1 class="text-xl font-bold">{{ $base ? "Nueva versión de {$base->codigo}" : 'Cargar documento' }}</h1>
    @if($base)<p class="text-sm text-gray-500">La versión {{ $base->version }} sigue vigente hasta que se apruebe la {{ $base->version + 1 }}.</p>@endif
    <div class="card space-y-3">
        @if($base)
            <input type="hidden" name="codigo" value="{{ $base->codigo }}">
        @else
            @include('partials.input', ['n' => 'codigo', 'l' => 'Código (ej. PR-SST-001)', 'v' => $d->codigo, 'req' => true])
            <p class="-mt-2 text-xs text-gray-500">Si el código ya existe, se carga como una nueva versión de ese documento.</p>
        @endif
        @include('partials.input', ['n' => 'nombre', 'l' => 'Nombre', 'v' => $d->nombre, 'req' => true])
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="etiqueta" for="tipo">Tipo</label>
                <select id="tipo" name="tipo" class="campo" required>
                    @foreach(\App\Models\Documento::TIPOS as $k => $l)<option value="{{ $k }}" @selected(old('tipo', $d->tipo) === $k)>{{ $l }}</option>@endforeach
                </select>
            </div>
            @include('partials.input', ['n' => 'proceso', 'l' => 'Proceso', 'v' => $d->proceso])
        </div>
        <div>
            <label class="etiqueta" for="archivo">Archivo (PDF, Word, Excel, PowerPoint o imagen; máx. 20 MB)</label>
            <input id="archivo" name="archivo" type="file" required class="campo" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,image/*">
            @error('archivo')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div><label class="etiqueta" for="cambios">{{ $base ? 'Qué cambió en esta versión' : 'Descripción' }}</label><textarea id="cambios" name="cambios" rows="2" class="campo">{{ old('cambios') }}</textarea></div>
        @include('partials.input', ['n' => 'revisar_antes', 'l' => 'Revisar antes de (opcional)', 'v' => null, 't' => 'date'])
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="requiere_lectura" value="1" @checked(old('requiere_lectura', $d->requiere_lectura)) class="h-5 w-5 rounded"> Todos los usuarios deben leerlo y confirmar la lectura</label>
    </div>
    <button class="btn btn-primario w-full">Cargar para revisión</button>
</form>
@endsection
