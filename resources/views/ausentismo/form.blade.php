@extends('layouts.app')
@section('titulo', 'Incapacidad')
@section('contenido')
<form method="POST" enctype="multipart/form-data" action="{{ $i->exists ? route('ausentismo.update', $i) : route('ausentismo.store') }}" class="mx-auto max-w-xl space-y-4">
    @csrf @if($i->exists) @method('PUT') @endif
    <h1 class="text-xl font-bold">{{ $i->exists ? 'Editar incapacidad' : 'Registrar incapacidad' }}</h1>
    <div class="card space-y-3">
        <div>
            <label class="etiqueta" for="trabajador_id">Trabajador</label>
            <select id="trabajador_id" name="trabajador_id" required class="campo">
                <option value="">Elegir…</option>
                @foreach($trabajadores as $t)<option value="{{ $t->id }}" @selected(old('trabajador_id', $i->trabajador_id) == $t->id)>{{ $t->nombre }} · CC {{ $t->cedula }}</option>@endforeach
            </select>
            @error('trabajador_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="etiqueta" for="origen">Origen</label>
            <select id="origen" name="origen" required class="campo">
                @foreach(\App\Models\Incapacidad::ORIGENES as $k => $l)<option value="{{ $k }}" @selected(old('origen', $i->origen) === $k)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div class="grid grid-cols-2 gap-3">
            @include('partials.input', ['n' => 'desde', 'l' => 'Desde', 'v' => $i->desde, 't' => 'date', 'req' => true])
            @include('partials.input', ['n' => 'hasta', 'l' => 'Hasta', 'v' => $i->hasta, 't' => 'date', 'req' => true])
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="prorroga" value="1" @checked(old('prorroga', $i->prorroga)) class="h-5 w-5 rounded"> Es prórroga de una incapacidad anterior</label>
        <div>
            <label class="etiqueta" for="diagnostico">Diagnóstico (código CIE-10, opcional)</label>
            <input id="diagnostico" name="diagnostico" maxlength="200" value="{{ old('diagnostico', $i->diagnostico) }}" class="campo" autocomplete="off">
            <p class="mt-1 text-xs text-gray-500">Dato sensible de salud: se guarda cifrado y solo lo ven SST y gestión humana.</p>
        </div>
        <div>
            <label class="etiqueta" for="soporte">Soporte (PDF o foto, máx. 5 MB)</label>
            <input id="soporte" name="soporte" type="file" accept="application/pdf,image/*" class="campo">
            @if($i->soporte_path)<p class="mt-1 text-xs text-gray-500">Ya tiene soporte; sube otro solo si quieres reemplazarlo.</p>@endif
            @error('soporte')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div><label class="etiqueta" for="observaciones">Observaciones</label><textarea id="observaciones" name="observaciones" rows="2" class="campo">{{ old('observaciones', $i->observaciones) }}</textarea></div>
    </div>
    <button class="btn btn-primario w-full">Guardar</button>
</form>
@endsection
