@extends('layouts.app')
@section('titulo', $t->exists ? 'Editar trabajador' : 'Nuevo trabajador')
@section('contenido')
<form method="POST" action="{{ $t->exists ? route('trabajadores.update', $t) : route('trabajadores.store') }}" class="mx-auto max-w-2xl space-y-4"
      x-data="{ acceso: {{ old('acceso', $t->user?->activo ? 1 : 0) ? 'true' : 'false' }} }">
    @csrf @if($t->exists) @method('PUT') @endif
    <h1 class="text-xl font-bold">{{ $t->exists ? $t->nombre : 'Nuevo trabajador' }}</h1>

    <section class="card grid gap-3 sm:grid-cols-2">
        <h2 class="font-semibold sm:col-span-2">Datos personales</h2>
        @include('partials.input', ['n' => 'nombre', 'l' => 'Nombres y apellidos', 'v' => $t->nombre, 'req' => true])
        @include('partials.input', ['n' => 'cedula', 'l' => 'Cédula', 'v' => $t->cedula, 'req' => true, 't' => 'number'])
        @include('partials.input', ['n' => 'cargo', 'l' => 'Cargo', 'v' => $t->cargo])
        @include('partials.input', ['n' => 'telefono', 'l' => 'Teléfono', 'v' => $t->telefono, 't' => 'tel'])
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="activo" value="1" class="h-5 w-5 rounded" @checked(old('activo', $t->activo))> Trabajador activo</label>
    </section>

    <section class="card grid gap-3 sm:grid-cols-3">
        <h2 class="font-semibold sm:col-span-3">Seguridad social</h2>
        @include('partials.input', ['n' => 'eps', 'l' => 'EPS', 'v' => $t->eps])
        @include('partials.input', ['n' => 'afp', 'l' => 'Fondo de pensiones', 'v' => $t->afp])
        @include('partials.input', ['n' => 'arl', 'l' => 'ARL', 'v' => $t->arl ?? \App\Models\Registro::empresaActual()?->arl])
    </section>

    <section class="card grid gap-3 sm:grid-cols-2">
        <h2 class="font-semibold sm:col-span-2">Documentos con vencimiento</h2>
        @php
            $licencias = old('licencias', array_map(fn ($l) => ['categoria' => $l['categoria'], 'vence' => $l['vence']?->format('Y-m-d')], $t->licenciasLista()));
        @endphp
        <div class="sm:col-span-2" x-data="{ licencias: @js(array_values((array) $licencias)) }">
            <p class="etiqueta">Licencias de conducción</p>
            <template x-for="(l, i) in licencias" :key="i">
                <div class="mb-2 grid gap-2 rounded-lg bg-gray-50 p-3 ring-1 ring-gray-200 sm:grid-cols-2">
                    <div>
                        <label class="text-xs text-gray-500" :for="`lic-${i}-cat`">Categoría</label>
                        <select :id="`lic-${i}-cat`" :name="`licencias[${i}][categoria]`" x-model="l.categoria" class="campo" required>
                            <option value="">Elige la categoría</option>
                            @foreach(\App\Models\Trabajador::CATEGORIAS as $c => $etiqueta)<option value="{{ $c }}">{{ $etiqueta }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="text-xs text-gray-500" :for="`lic-${i}-vence`">Vence</label>
                        <input type="date" :id="`lic-${i}-vence`" :name="`licencias[${i}][vence]`" x-model="l.vence" class="campo">
                    </div>
                    <button type="button" class="text-left text-sm text-red-600 sm:col-span-2" @click="licencias.splice(i, 1)">Quitar esta licencia</button>
                </div>
            </template>
            <p class="mb-2 text-sm text-gray-500" x-show="!licencias.length">No conduce. Agrega una licencia por cada categoría que tenga.</p>
            <button type="button" class="btn btn-sec w-full" @click="licencias.push({ categoria: '', vence: '' })">+ Agregar licencia</button>
            <p class="mt-1 text-xs text-gray-500">Moto: A1 o A2. Carro y motocarro: B si es particular, C si es de servicio público. Cada categoría tiene su propio vencimiento.</p>
            @foreach($errors->get('licencias*') as $mensajes)<p class="mt-1 text-sm text-red-700">{{ $mensajes[0] }}</p>@endforeach
        </div>
        @include('partials.input', ['n' => 'examen_medico_vence', 'l' => 'Próximo examen médico ocupacional', 'v' => $t->examen_medico_vence, 't' => 'date'])
        @include('partials.input', ['n' => 'alturas_certificado_vence', 'l' => 'Vence certificado de alturas', 'v' => $t->alturas_certificado_vence, 't' => 'date'])
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="apto_alturas" value="1" class="h-5 w-5 rounded" @checked(old('apto_alturas', $t->apto_alturas))>
            Concepto médico apto para trabajo en alturas</label>
        <p class="text-xs text-gray-500 sm:col-span-2">Solo se registra el concepto de aptitud; la historia clínica permanece en la IPS (Resolución 1843 de 2025).</p>
    </section>

    <section class="card space-y-3">
        <label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="acceso" value="1" x-model="acceso" class="h-5 w-5 rounded"> Acceso a la aplicación</label>
        <div x-show="acceso" x-cloak class="grid gap-3 sm:grid-cols-2">
            @include('partials.input', ['n' => 'email', 'l' => 'Correo (usuario)', 'v' => $t->user?->email, 't' => 'email'])
            <div>
                <label class="etiqueta" for="rol">Rol</label>
                <select id="rol" name="rol" class="campo">
                    @foreach($roles as $k => $l)<option value="{{ $k }}" @selected(old('rol', $t->user?->rol ?? 'operativo') === $k)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <p class="text-xs text-gray-500 sm:col-span-2">Al crear el acceso le enviamos un correo para que cree su contraseña. Si quitas el acceso, la cuenta queda desactivada.</p>
        </div>
    </section>

    <button class="btn btn-primario w-full">Guardar</button>
</form>
@endsection
