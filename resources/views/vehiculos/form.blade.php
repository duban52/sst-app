@extends('layouts.app')
@section('titulo', $v->exists ? 'Editar vehículo' : 'Nuevo vehículo')
@section('contenido')
<form method="POST" action="{{ $v->exists ? route('vehiculos.update', $v) : route('vehiculos.store') }}" class="mx-auto max-w-2xl space-y-4">
    @csrf @if($v->exists) @method('PUT') @endif
    <h1 class="text-xl font-bold">{{ $v->exists ? 'Vehículo '.$v->placa : 'Nuevo vehículo' }}</h1>
    <section class="card grid gap-3 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <p class="etiqueta">Tipo</p>
            <div class="flex gap-1.5">
                @foreach(\App\Models\Vehiculo::TIPOS as $k => $l)
                    <label class="opcion has-[:checked]:bg-marca-600 has-[:checked]:text-white"><input type="radio" name="tipo" value="{{ $k }}" class="sr-only" @checked(old('tipo', $v->tipo) === $k)>{{ $l }}</label>
                @endforeach
            </div>
        </div>
        @include('partials.input', ['n' => 'placa', 'l' => 'Placa', 'v' => $v->placa, 'req' => true])
        @include('partials.input', ['n' => 'marca', 'l' => 'Marca', 'v' => $v->marca])
        @include('partials.input', ['n' => 'linea', 'l' => 'Línea', 'v' => $v->linea])
        @include('partials.input', ['n' => 'modelo', 'l' => 'Modelo (año)', 'v' => $v->modelo, 't' => 'number'])
        @include('partials.input', ['n' => 'cilindraje', 'l' => 'Cilindraje (cc)', 'v' => $v->cilindraje, 't' => 'number'])
        @include('partials.input', ['n' => 'kilometraje', 'l' => 'Kilometraje actual', 'v' => $v->kilometraje, 't' => 'number'])
        <div>
            <label class="etiqueta" for="propiedad">Propiedad (para el PESV)</label>
            <select id="propiedad" name="propiedad" class="campo">
                @foreach(\App\Support\Pesv::PROPIEDAD as $k => $l)<option value="{{ $k }}" @selected(old('propiedad', $v->propiedad ?? 'propio') === $k)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div class="sm:col-span-2">
            <label class="etiqueta" for="conductor_id">Conductor asignado</label>
            <select id="conductor_id" name="conductor_id" class="campo">
                <option value="">Sin asignar</option>
                @foreach($conductores as $c)<option value="{{ $c->id }}" @selected(old('conductor_id', $v->conductor_id) == $c->id)>{{ $c->nombre }} · {{ $c->cedula }}</option>@endforeach
            </select>
        </div>
    </section>
    <section class="card grid gap-3 sm:grid-cols-3">
        <h2 class="font-semibold sm:col-span-3">Documentos</h2>
        @include('partials.input', ['n' => 'soat_vence', 'l' => 'Vence SOAT', 'v' => $v->soat_vence, 't' => 'date'])
        @include('partials.input', ['n' => 'tecnomecanica_vence', 'l' => 'Vence técnico-mecánica', 'v' => $v->tecnomecanica_vence, 't' => 'date'])
        @include('partials.input', ['n' => 'poliza_vence', 'l' => 'Vence póliza todo riesgo', 'v' => $v->poliza_vence, 't' => 'date'])
        <p class="text-xs text-gray-500 sm:col-span-3">Con SOAT o técnico-mecánica vencidos, el preoperacional marca el vehículo como no apto.</p>
    </section>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="activo" value="1" class="h-5 w-5 rounded" @checked(old('activo', $v->activo))> Vehículo activo</label>
    <button class="btn btn-primario w-full">Guardar</button>
</form>
@endsection
