@extends('layouts.app')
@section('titulo', $empresa->exists ? 'Editar empresa' : 'Nueva empresa')
@section('contenido')
<form method="POST" action="{{ $empresa->exists ? route('empresas.update', $empresa) : route('empresas.store') }}" class="mx-auto max-w-2xl space-y-4">
    @csrf @if($empresa->exists) @method('PUT') @endif
    <h1 class="text-xl font-bold">{{ $empresa->exists ? 'Editar empresa' : 'Nueva empresa' }}</h1>
    <div class="card grid gap-3 sm:grid-cols-2">
        @include('partials.input', ['n' => 'nombre', 'l' => 'Razón social', 'v' => $empresa->nombre, 'req' => true])
        @include('partials.input', ['n' => 'nit', 'l' => 'NIT', 'v' => $empresa->nit, 'req' => true])
        @include('partials.input', ['n' => 'ciudad', 'l' => 'Ciudad', 'v' => $empresa->ciudad])
        @include('partials.input', ['n' => 'direccion', 'l' => 'Dirección', 'v' => $empresa->direccion])
        @include('partials.input', ['n' => 'telefono', 'l' => 'Teléfono', 'v' => $empresa->telefono])
        @include('partials.input', ['n' => 'arl', 'l' => 'ARL', 'v' => $empresa->arl])
        @include('partials.input', ['n' => 'actividad_economica', 'l' => 'Actividad económica', 'v' => $empresa->actividad_economica])
        <div>
            <label class="etiqueta" for="clase_riesgo">Clase de riesgo (Decreto 1295 de 1994)</label>
            <select id="clase_riesgo" name="clase_riesgo" class="campo">
                @foreach([1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V'] as $k => $l)<option value="{{ $k }}" @selected(old('clase_riesgo', $empresa->clase_riesgo) == $k)>Riesgo {{ $l }}</option>@endforeach
            </select>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="activo" value="1" class="h-5 w-5 rounded" @checked(old('activo', $empresa->activo))> Empresa activa</label>
    </div>
    @unless($empresa->exists)
        <div class="card grid gap-3 sm:grid-cols-2">
            <p class="text-sm text-gray-600 sm:col-span-2">Administrador SST de la empresa. Recibirá un correo para crear su contraseña.</p>
            @include('partials.input', ['n' => 'admin_nombre', 'l' => 'Nombre', 'v' => null, 'req' => true])
            @include('partials.input', ['n' => 'admin_email', 'l' => 'Correo', 'v' => null, 't' => 'email', 'req' => true])
        </div>
    @endunless
    <button class="btn btn-primario w-full">Guardar</button>
</form>
@endsection
