@extends('layouts.app')
@section('titulo', $empresa->exists ? 'Editar empresa' : 'Nueva empresa')
@section('contenido')
<form method="POST" action="{{ $empresa->exists ? route('empresas.update', $empresa) : route('empresas.store') }}" class="mx-auto max-w-2xl space-y-4" enctype="multipart/form-data">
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

    {{-- Identidad corporativa: opcional. Sin cambios, la empresa se ve con el estándar de la aplicación. --}}
    @php
        $pal = $empresa->paleta();
        $aj = fn ($k) => old('ajustes.'.$k, $empresa->ajustes[$k] ?? null);
    @endphp
    <section class="card space-y-3" x-data="{ usar: @js((bool) old('usar_marca', $empresa->tieneMarca())), p: @js(old('color_primario', $pal['600'])), s: @js(old('color_secundario', $empresa->color_secundario ?? '')), logo: null }">
        <div>
            <h2 class="font-semibold">Identidad corporativa</h2>
            <p class="text-sm text-gray-600">Colores y logo con los que la empresa ve la aplicación y sus documentos. Es opcional: si no se cambia, se usa el estándar.</p>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="usar_marca" value="1" x-model="usar" class="h-5 w-5 rounded"> Usar colores propios de la empresa</label>
        <div x-show="usar" x-cloak class="grid gap-3 sm:grid-cols-2">
            <div>
                <label class="etiqueta" for="color_primario">Color principal</label>
                <div class="flex items-center gap-2">
                    <input type="color" x-model="p" class="h-11 w-20 rounded-lg ring-1 ring-gray-300" aria-label="Elegir color principal">
                    <input id="color_primario" name="color_primario" x-model="p" class="campo font-mono" maxlength="7" placeholder="#1d4ed8" :disabled="!usar">
                </div>
                <p class="mt-1 text-xs text-gray-500">Barra superior, botones y enlaces. Debe ser oscuro para que el texto blanco se lea.</p>
                @error('color_primario')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="etiqueta" for="color_secundario">Color secundario (opcional)</label>
                <div class="flex items-center gap-2">
                    <input type="color" :value="s || '#1e40af'" @input="s = $event.target.value" class="h-11 w-20 rounded-lg ring-1 ring-gray-300" aria-label="Elegir color secundario">
                    <input id="color_secundario" name="color_secundario" x-model="s" class="campo font-mono" maxlength="7" placeholder="Automático" :disabled="!usar">
                </div>
                <p class="mt-1 text-xs text-gray-500">Botones al pasar el mouse y degradados. Si se deja vacío, se calcula del principal.</p>
                @error('color_secundario')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <p class="etiqueta">Vista previa</p>
                <div class="rounded-lg ring-1 ring-gray-200" style="overflow:hidden">
                    <div class="flex items-center gap-2 px-4 py-3 font-bold text-white" :style="'background:' + p">
                        <span x-text="@js($aj('nombre_corto') ?: ($empresa->nombre ?: 'Nombre de la empresa'))"></span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 bg-white p-3">
                        <span class="btn text-white" :style="'background:' + p">Botón principal</span>
                        <span class="btn text-white" :style="'background:' + (s || p)">Secundario</span>
                        <span class="text-sm font-semibold" :style="'color:' + p">Enlace →</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label class="etiqueta" for="logo">Logo (PNG, JPG o WEBP, máximo 2 MB)</label>
                <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="campo text-sm"
                       @change="logo = $event.target.files[0] ? URL.createObjectURL($event.target.files[0]) : null">
                <p class="mt-1 text-xs text-gray-500">Sale en la barra superior y en el encabezado de los PDF y formatos impresos. Mejor horizontal y con fondo transparente o blanco.</p>
                @error('logo')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            <div class="flex items-center gap-3">
                <template x-if="logo"><img :src="logo" alt="Logo nuevo" class="rounded-lg bg-white p-2 ring-1 ring-gray-200" style="max-height:4rem;max-width:12rem;object-fit:contain"></template>
                @if($empresa->logo_path)
                    <img x-show="!logo" src="{{ route('marca.logo', [$empresa, 'v' => $empresa->updated_at?->timestamp]) }}" alt="Logo actual" class="rounded-lg bg-white p-2 ring-1 ring-gray-200" style="max-height:4rem;max-width:12rem;object-fit:contain">
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="quitar_logo" value="1" class="h-5 w-5 rounded"> Quitar logo</label>
                @endif
            </div>
        </div>
    </section>

    <section class="card grid gap-3 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <h2 class="font-semibold">Opciones de la empresa</h2>
            <p class="text-sm text-gray-600">Lo que se deje vacío usa el estándar.</p>
        </div>
        <div>
            <label class="etiqueta" for="aj-nombre">Nombre corto en la barra superior</label>
            <input id="aj-nombre" name="ajustes[nombre_corto]" value="{{ $aj('nombre_corto') }}" maxlength="40" class="campo" placeholder="Razón social">
        </div>
        <div>
            <label class="etiqueta" for="aj-encabezado">Encabezado de los documentos</label>
            <input id="aj-encabezado" name="ajustes[encabezado]" value="{{ $aj('encabezado') }}" maxlength="120" class="campo" placeholder="{{ \App\Models\Empresa::AJUSTES['encabezado'] }}">
            @error('ajustes.encabezado')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
            <label class="etiqueta" for="aj-pie">Pie de página de los PDF (opcional)</label>
            <input id="aj-pie" name="ajustes[pie]" value="{{ $aj('pie') }}" maxlength="300" class="campo" placeholder="P. ej. Documento controlado. Si está impreso, es copia no controlada.">
        </div>
        <div>
            <label class="etiqueta" for="aj-jornada">Jornada para el reporte de preoperacionales</label>
            <select id="aj-jornada" name="ajustes[jornada]" class="campo">
                @foreach(\App\Support\Cumplimiento::JORNADAS as $k => $l)<option value="{{ $k }}" @selected(($aj('jornada') ?? \App\Models\Empresa::AJUSTES['jornada']) === $k)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="etiqueta" for="aj-festivos">Festivos en ese reporte</label>
            <select id="aj-festivos" name="ajustes[festivos]" class="campo">
                @php $fest = $aj('festivos'); $fest = $fest === null ? '1' : ((string) (int) filter_var($fest, FILTER_VALIDATE_BOOL)); @endphp
                <option value="1" @selected($fest === '1')>No se exigen (estándar)</option>
                <option value="0" @selected($fest === '0')>Se exigen</option>
            </select>
        </div>
        @if($empresa->exists)
            <p class="text-sm text-gray-600 sm:col-span-2">Las preguntas del ATS, el permiso de alturas, los preoperacionales y demás formatos se ajustan en
                <b>Menú › Formatos</b> estando dentro de la empresa.</p>
        @endif
    </section>
    @unless($empresa->exists)
        <div class="card grid gap-3 sm:grid-cols-2">
            <p class="text-sm text-gray-600 sm:col-span-2">Administrador SST de la empresa. Queda también en Trabajadores y usuarios, y recibirá un correo para crear su contraseña.</p>
            @include('partials.input', ['n' => 'admin_nombre', 'l' => 'Nombre', 'v' => null, 'req' => true])
            @include('partials.input', ['n' => 'admin_email', 'l' => 'Correo', 'v' => null, 't' => 'email', 'req' => true])
            @include('partials.input', ['n' => 'admin_cedula', 'l' => 'Cédula', 'v' => null, 't' => 'number', 'req' => true])
            @include('partials.input', ['n' => 'admin_cargo', 'l' => 'Cargo', 'v' => 'Administrador SST'])
        </div>
    @endunless
    <button class="btn btn-primario w-full">Guardar</button>
</form>
@endsection
