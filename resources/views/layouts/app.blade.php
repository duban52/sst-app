<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    @include('partials.sin-zoom')
    @php $empresaActual = \App\Models\Empresa::find(\App\Support\Tenant::id()); $paleta = ($empresaActual ?? new \App\Models\Empresa)->paleta(); @endphp
    <meta name="theme-color" content="{{ $paleta['600'] }}">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/icono.svg" type="image/svg+xml">
    <title>@yield('titulo', 'Inicio') · {{ config('app.name') }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="sst-usuario" content="{{ auth()->id() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if($empresaActual?->tieneMarca())
        {{-- Colores de la empresa: reemplazan los tonos de marca que usa toda la interfaz (no requiere recompilar estilos). --}}
        <style>:root, :host { --color-marca-50: {{ $paleta['50'] }}; --color-marca-600: {{ $paleta['600'] }}; --color-marca-700: {{ $paleta['700'] }}; }</style>
    @endif
</head>
<body class="min-h-screen bg-gray-50 text-gray-900 antialiased">
@include('partials.splash', [
    'splashLogo' => $empresaActual?->logo_path ? route('marca.logo', [$empresaActual, 'v' => $empresaActual->updated_at?->timestamp]) : '/icono.svg',
    'splashNombre' => $empresaActual?->nombreVisible() ?? config('app.name'),
    'splashColor' => $paleta['600'],
])
@php $u = auth()->user(); @endphp
@if($empresaActual && $u->esRol('operativo', 'supervisor', 'admin_sst', 'gerencia'))
    @php
        // Formatos que se guardan en el teléfono para llenarlos sin señal.
        $precarga = collect([route('inicio'), route('preop.elegir', ['todos' => 1])])
            ->merge(\App\Models\Plantilla::where('clave', 'not like', 'preop_%')->pluck('clave')->map(fn ($c) => route('registros.create', $c)))
            ->merge(\App\Models\Vehiculo::where('activo', true)->when($u->rol === 'operativo', fn ($q) => $q->where('conductor_id', $u->trabajador?->id ?? 0))
                ->get()->map(fn ($v) => route('registros.create', [\App\Models\Plantilla::PREOP[$v->tipo], 'vehiculo' => $v->id])));
    @endphp
    <meta name="sst-precarga" content="{{ $precarga->values()->toJson() }}">
@endif
<header class="no-print sticky top-0 z-40 bg-marca-600 text-white shadow">
    <div class="mx-auto flex max-w-5xl items-center gap-3 px-4 py-3">
        <a href="{{ route('inicio') }}" class="flex items-center gap-2 font-bold">
            @if($empresaActual?->logo_path)
                <img src="{{ route('marca.logo', [$empresaActual, 'v' => $empresaActual->updated_at?->timestamp]) }}" class="rounded bg-white p-0.5" style="height:2rem;max-width:7rem;object-fit:contain" alt="Logo de {{ $empresaActual->nombre }}">
            @else
                <img src="/icono.svg" class="h-7 w-7 rounded bg-white p-0.5" alt="">
            @endif
            <span class="truncate">{{ $empresaActual?->nombreVisible() ?? config('app.name') }}</span>
        </a>
        {{-- Menú de la aplicación y, aparte, la cuenta (perfil y sesión). --}}
        <div class="ml-auto flex items-center gap-1" x-data="{ menu: false, cuenta: false }">
            <button @click="menu = !menu; cuenta = false" class="flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium hover:bg-white/10" :aria-expanded="menu" aria-controls="menu-app">
                <span aria-hidden="true" class="text-lg leading-none">☰</span> Menú
            </button>
            <button @click="cuenta = !cuenta; menu = false" class="rounded-full p-0.5 ring-2 ring-white/40 hover:ring-white" :aria-expanded="cuenta" aria-controls="menu-cuenta" aria-label="Mi cuenta">
                @include('partials.avatar', ['usuario' => $u, 'tam' => 'h-9 w-9 text-sm'])
            </button>
            <div id="menu-cuenta" x-show="cuenta" x-cloak @click.outside="cuenta = false"
                 class="absolute right-4 top-14 w-64 rounded-xl bg-white p-2 text-gray-800 shadow-xl ring-1 ring-gray-200">
                <div class="flex items-center gap-3 px-3 py-2">
                    @include('partials.avatar', ['usuario' => $u, 'tam' => 'h-11 w-11 text-base', 'fondo' => 'bg-marca-50 ring-1 ring-marca-600/30'])
                    <div class="min-w-0"><p class="truncate font-semibold">{{ $u->name }}</p><p class="text-xs text-gray-500">{{ \App\Models\User::ROLES[$u->rol] }}</p></div>
                </div>
                <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('perfil') }}">Mi perfil, foto y firma</a>
                <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('perfil') }}#seguridad">Contraseña y seguridad</a>
                <form method="POST" action="{{ route('logout') }}" data-salir>@csrf
                    <button class="w-full rounded-lg px-3 py-2 text-left text-red-700 hover:bg-red-50">Cerrar sesión</button>
                </form>
            </div>
            <nav id="menu-app" x-show="menu" x-cloak @click.outside="menu = false" aria-label="Menú de la aplicación"
                 class="absolute right-4 top-14 max-h-[calc(100dvh-9rem)] w-64 overflow-y-auto overscroll-contain rounded-xl bg-white p-2 text-gray-800 shadow-xl ring-1 ring-gray-200">
                @if($u->esRol('admin_sst', 'gerencia', 'auditor'))
                    <a class="block rounded-lg px-3 py-2 font-semibold hover:bg-gray-100" href="{{ route('sistema') }}">Sistema de gestión</a>
                    <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('indicadores.index') }}">Indicadores</a>
                    <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('pesv.index') }}">Seguridad vial (PESV)</a>
                    <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('matrices.index', 'mensajes') }}">Mensajes de autocuidado y pausas</a>
                    @if($u->esRol('admin_sst'))<a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('matrices.index', 'formacion') }}">Matriz de formación</a>@endif
                @endif
                @if($u->esRol('gerencia', 'admin_sst', 'supervisor', 'auditor', 'gestion_humana'))
                    <a class="block rounded-lg px-3 py-2 font-semibold hover:bg-gray-100" href="{{ route('reportes.index') }}">Reportes de cumplimiento</a>
                @endif
                @if($u->esRol('gerencia', 'admin_sst', 'supervisor', 'gestion_humana', 'auditor'))
                    <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('horas-extra.index') }}">Horas extra</a>
                    <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('nomina.index') }}">Novedades de nómina</a>
                @endif
                <a class="block rounded-lg px-3 py-2 font-semibold text-red-700 hover:bg-red-50" href="{{ route('eventos.create') }}">Reportar un peligro, incidente o accidente</a>
                <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('guias') }}">Guías: colores, emergencias y convivencia</a>
                <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('eventos.index') }}">Incidentes y accidentes</a>
                @if($u->esRol('admin_sst', 'gestion_humana'))
                    <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('examenes.index') }}">Evaluaciones médicas</a>
                @endif
                @if(\App\Models\ComiteMiembro::esMiembro($u, 'convivencia'))
                    <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('quejas.index') }}">Quejas de convivencia</a>
                @endif
                <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('quejas.create') }}">Queja de convivencia (confidencial)</a>
                <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('documentos.index') }}">Documentos</a>
                <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('registros.index', 'capacitaciones') }}">{{ \App\Models\Plantilla::puede($u, 'capacitacion') ? 'Capacitaciones' : 'Mis capacitaciones' }}</a>
                <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('registros.index', 'permisos') }}">Permisos laborales</a>
                <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('registros.index', 'inspecciones') }}">Inspecciones</a>
                <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('registros.index', 'epp') }}">{{ \App\Models\Plantilla::puede($u, 'epp') ? 'Entregas de EPP' : 'Mis EPP recibidos' }}</a>
                @if($u->esRol('admin_sst', 'gestion_humana', 'gerencia', 'auditor'))
                    <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('ausentismo.index') }}">Ausentismo</a>
                @endif
                @if($u->esRol('gerencia', 'admin_sst', 'supervisor', 'auditor'))
                    <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('vehiculos.index') }}">Vehículos</a>
                @endif
                @if($u->esRol('admin_sst'))
                    <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('trabajadores.index') }}">Trabajadores y usuarios</a>
                    <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('plantillas.index') }}">Formatos</a>
                    <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('bitacora', $u->rol === 'superadmin' ? ['global' => 1] : []) }}">Bitácora</a>
                @endif
                @if($u->rol === 'superadmin')
                    <a class="block rounded-lg px-3 py-2 hover:bg-gray-100" href="{{ route('empresas.index') }}">Empresas</a>
                @endif
                <a class="mt-1 block rounded-lg border-t border-gray-100 px-3 py-2 text-gray-600 hover:bg-gray-100" href="{{ route('acerca') }}">Acerca de</a>
            </nav>
        </div>
    </div>
</header>

<main class="mx-auto max-w-5xl px-4 pb-28 pt-4">
    <div x-data="sinConexion" class="no-print">
        <div x-show="!online" x-cloak class="mb-3 rounded-lg bg-gray-800 px-4 py-2 text-sm text-white">Sin conexión. Puedes llenar los formatos que ya abriste; se enviarán solos cuando vuelva la señal.</div>
        <template x-if="items.length">
            <div class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200" role="status">
                <p class="font-semibold" x-text="items.length === 1 ? '1 formato guardado en el teléfono' : items.length + ' formatos guardados en el teléfono'"></p>
                <template x-for="i in items" :key="i.id">
                    <div class="mt-1 flex items-start justify-between gap-2">
                        <span><span x-text="nombre(i)"></span> · <span x-text="i.fecha"></span>
                            <span x-show="i.estado === 'error'" class="block text-red-700" x-text="'No se pudo enviar: ' + i.error"></span></span>
                        <button x-show="i.estado === 'error'" type="button" class="shrink-0 text-red-700 underline" @click="descartar(i)">Descartar</button>
                    </div>
                </template>
                <button type="button" class="btn btn-sec mt-2" @click="enviar()" :disabled="enviando || !online" x-text="enviando ? 'Enviando…' : (online ? 'Enviar ahora' : 'Se enviarán al volver la señal')"></button>
            </div>
        </template>
    </div>
    @foreach (['ok' => 'bg-green-50 text-green-800 ring-green-200', 'error' => 'bg-red-50 text-red-800 ring-red-200', 'info' => 'bg-blue-50 text-blue-800 ring-blue-200'] as $tipo => $clase)
        @if(session($tipo))
            <div class="no-print mb-4 rounded-lg px-4 py-3 text-sm ring-1 {{ $clase }}" role="status">{{ session($tipo) }}</div>
        @endif
    @endforeach
    @if($errors->any())
        {{-- Cada error lleva su campo: resources/js/validacion.js baja hasta él y lo marca. --}}
        <div class="no-print mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200" role="alert" data-errores>
            <p class="font-semibold">Revisa los datos marcados:</p>
            <ul class="ml-4 list-disc">
                @foreach($errors->messages() as $clave => $mensajes)
                    @foreach($mensajes as $e)<li data-clave="{{ $clave }}" data-msg="{{ $e }}"><button type="button" class="text-left">{{ $e }}</button></li>@endforeach
                @endforeach
            </ul>
        </div>
    @endif
    @yield('contenido')
    @include('mensajes.modal')
</main>

@if(\App\Support\Tenant::id())
<nav class="no-print fixed inset-x-0 bottom-0 z-30 border-t border-gray-200 bg-white pb-[env(safe-area-inset-bottom)]">
    <div class="mx-auto grid max-w-xl grid-cols-4 text-xs">
        @php $tabs = [
            ['inicio', 'Inicio', '⌂', route('inicio')],
            ['preop', 'Preoperacional', '🛵', $u->esRol('operativo', 'supervisor', 'admin_sst', 'gerencia') ? route('preop.elegir') : route('registros.index', 'preop')],
            ['ats', 'ATS', '📋', route('registros.index', 'ats')],
            ['alturas', 'Alturas', '🪜', route('registros.index', 'alturas')],
        ]; @endphp
        @foreach($tabs as [$clave, $label, $icono, $url])
            @php $activo = request()->routeIs('inicio') ? $clave === 'inicio' : str_contains(request()->path(), $clave); @endphp
            <a href="{{ $url }}" class="flex flex-col items-center gap-0.5 py-2 {{ $activo ? 'text-marca-600 font-semibold' : 'text-gray-600' }}">
                <span class="text-xl leading-none" aria-hidden="true">{{ $icono }}</span>{{ $label }}
            </a>
        @endforeach
    </div>
</nav>
@endif
</body>
</html>
