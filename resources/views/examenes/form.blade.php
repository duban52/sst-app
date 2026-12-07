@extends('layouts.app')
@section('titulo', 'Evaluación médica')
@section('contenido')
<form method="POST" enctype="multipart/form-data" action="{{ $x->exists ? route('examenes.update', $x) : route('examenes.store') }}" class="mx-auto max-w-xl space-y-4">
    @csrf @if($x->exists) @method('PUT') @endif
    <h1 class="text-xl font-bold">{{ $x->exists ? 'Editar evaluación médica' : 'Registrar evaluación médica' }}</h1>
    <div class="card space-y-3">
        @foreach(['trabajador_id' => ['Trabajador', $trabajadores], 'tipo' => ['Tipo de evaluación', \App\Models\Examen::TIPOS], 'concepto' => ['Concepto de aptitud', \App\Models\Examen::CONCEPTOS]] as $n => [$l, $ops])
            <div>
                <label class="etiqueta" for="{{ $n }}">{{ $l }}</label>
                <select id="{{ $n }}" name="{{ $n }}" required class="campo">
                    <option value="">Elegir…</option>
                    @foreach($ops as $k => $o)<option value="{{ $k }}" @selected((string) old($n, $x->$n) === (string) $k)>{{ $o }}</option>@endforeach
                </select>
                @error($n)<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <div class="grid grid-cols-2 gap-3">
            @include('partials.input', ['n' => 'fecha', 'l' => 'Fecha', 'v' => $x->fecha, 't' => 'date', 'req' => true])
            @include('partials.input', ['n' => 'proximo', 'l' => 'Próxima evaluación', 'v' => $x->proximo, 't' => 'date'])
        </div>
        @include('partials.input', ['n' => 'ips', 'l' => 'IPS o médico', 'v' => $x->ips])
        @foreach(['restricciones' => 'Restricciones (obligatorio si es apto con restricciones)', 'recomendaciones' => 'Recomendaciones'] as $n => $l)
            <div><label class="etiqueta" for="{{ $n }}">{{ $l }}</label><textarea id="{{ $n }}" name="{{ $n }}" rows="2" class="campo">{{ old($n, $x->$n) }}</textarea>
                @error($n)<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
        @endforeach
        <div>
            <label class="etiqueta" for="soporte">Certificado de aptitud (PDF o foto)</label>
            <input id="soporte" name="soporte" type="file" accept="application/pdf,image/*" class="campo">
            @if($x->soporte_path)<a href="{{ route('examenes.soporte', $x) }}" class="text-sm text-marca-600 underline">Ver certificado cargado</a>@endif
        </div>
    </div>
    <button class="btn btn-primario w-full">Guardar</button>
</form>
@endsection
