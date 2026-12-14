@extends('layouts.app')
@section('titulo', 'Horas extra')
@section('contenido')
@php $nuevo = ! $h->exists; $marcados = old('trabajadores', $marcados); @endphp
<form method="POST" action="{{ $nuevo ? route('horas-extra.store') : route('horas-extra.update', $h) }}" class="mx-auto max-w-xl space-y-4"
      x-data="{ buscar: '', n: {{ count($marcados) }}, contar() { this.n = this.$root.querySelectorAll('input[name=\'trabajadores[]\']:checked').length } }">
    @csrf @if(! $nuevo) @method('PUT') @endif
    <h1 class="text-xl font-bold">{{ $nuevo ? 'Registrar horas extra' : 'Editar horas extra' }}</h1>

    <div class="card space-y-3">
        @if($nuevo)
            <div>
                <p class="etiqueta">Trabajadores <span class="text-gray-500" x-text="n ? '(' + n + ' elegidos)' : ''"></span></p>
                <p class="mb-2 text-xs text-gray-500">Si varios hicieron la misma actividad en el mismo horario, márcalos a todos: se crea un registro por cada uno.</p>
                <input type="search" x-model="buscar" class="campo mb-2" placeholder="Buscar por nombre o cédula" aria-label="Buscar trabajador">
                <div id="trabajadores" class="space-y-1 overflow-y-auto rounded-lg p-2 ring-1 ring-gray-200" style="max-height: 16rem">
                    @foreach($trabajadores as $t)
                        <label class="flex items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-gray-50" data-texto="{{ mb_strtolower($t->nombre.' '.$t->cedula) }}" x-show="!buscar || $el.dataset.texto.includes(buscar.toLowerCase())">
                            <input type="checkbox" name="trabajadores[]" value="{{ $t->id }}" class="h-5 w-5 rounded" @checked(in_array($t->id, array_map('intval', (array) $marcados))) @change="contar()">
                            <span>{{ $t->nombre }} <span class="text-xs text-gray-500">· {{ $t->cargo ?: 'CC '.$t->cedula }}</span></span>
                        </label>
                    @endforeach
                </div>
                @error('trabajadores')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
        @else
            <div>
                <label class="etiqueta" for="trabajador_id">Trabajador</label>
                <select id="trabajador_id" name="trabajador_id" required class="campo">
                    @foreach($trabajadores as $t)<option value="{{ $t->id }}" @selected(old('trabajador_id', $h->trabajador_id) == $t->id)>{{ $t->nombre }} · CC {{ $t->cedula }}</option>@endforeach
                </select>
                @error('trabajador_id')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
        @endif

        @include('partials.input', ['n' => 'fecha', 'l' => 'Fecha de la hora extra', 'v' => $h->fecha, 't' => 'date', 'req' => true])
        <div class="grid grid-cols-2 gap-3">
            @include('partials.input', ['n' => 'hora_inicio', 'l' => 'Hora de inicio', 'v' => $h->hora_inicio, 't' => 'time', 'req' => true])
            @include('partials.input', ['n' => 'hora_fin', 'l' => 'Hora final', 'v' => $h->hora_fin, 't' => 'time', 'req' => true])
        </div>
        <p class="text-xs text-gray-500">Si la hora final es menor que la de inicio, se entiende que terminó al día siguiente. El total y el tipo de hora (diurna, nocturna, dominical o festiva) se calculan solos.</p>
        <div>
            <label class="etiqueta" for="actividad">Actividad realizada</label>
            <input id="actividad" name="actividad" required maxlength="300" value="{{ old('actividad', $h->actividad) }}" class="campo" list="actividades" autocomplete="off">
            <datalist id="actividades">@foreach($actividades as $a)<option value="{{ $a }}">@endforeach</datalist>
            @error('actividad')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div><label class="etiqueta" for="observaciones">Observaciones (opcional)</label><textarea id="observaciones" name="observaciones" rows="2" maxlength="1000" class="campo">{{ old('observaciones', $h->observaciones) }}</textarea></div>
    </div>
    @if(! $nuevo && $h->estado === 'rechazada')<p class="text-sm text-amber-800">Al guardar, el registro vuelve a quedar pendiente de aprobación.</p>@endif
    <button class="btn btn-primario w-full">Guardar</button>
    <a href="{{ url()->previous() }}" class="btn btn-sec w-full">Cancelar</a>
</form>
@endsection
