@extends('layouts.app')
@section('titulo', 'Inicio')
@section('contenido')
@php $u = auth()->user(); $entregaEpp = \App\Models\Plantilla::puede($u, 'epp'); $programa = \App\Models\Plantilla::puede($u, 'capacitacion'); @endphp
<div class="space-y-5">
    <h1 class="text-xl font-bold">Hola, {{ \Illuminate\Support\Str::of($u->name)->explode(' ')->first() }}</h1>

    @if($u->esRol('operativo', 'supervisor', 'admin_sst', 'gerencia'))
        <div class="grid grid-cols-3 gap-2">
            <a href="{{ route('preop.elegir') }}" class="card flex flex-col items-center gap-1 text-center {{ !$preopHoy && $miVehiculo->isNotEmpty() ? 'ring-2 ring-amber-400' : '' }}">
                <span class="text-3xl" aria-hidden="true">🛵</span><span class="text-sm font-semibold">Preoperacional</span>
                @if($miVehiculo->isNotEmpty() || $preopHoy)
                    <span class="text-xs {{ $preopHoy ? 'text-green-700' : 'text-amber-700' }}">{{ $preopHoy ? 'Hecho hoy' : 'Pendiente hoy' }}</span>
                @endif
            </a>
            <a href="{{ route('registros.create', 'ats') }}" class="card flex flex-col items-center gap-1 text-center">
                <span class="text-3xl" aria-hidden="true">📋</span><span class="text-sm font-semibold">Nuevo ATS</span>
            </a>
            <a href="{{ route('registros.create', 'alturas') }}" class="card flex flex-col items-center gap-1 text-center">
                <span class="text-3xl" aria-hidden="true">🪜</span><span class="text-sm font-semibold">Permiso de alturas</span>
            </a>
            <a href="{{ route('registros.index', 'inspecciones') }}" class="card flex flex-col items-center gap-1 text-center">
                <span class="text-3xl" aria-hidden="true">🔍</span><span class="text-sm font-semibold">Inspección</span>
            </a>
            <a href="{{ $entregaEpp ? route('registros.create', 'epp') : route('registros.index', 'epp') }}" class="card flex flex-col items-center gap-1 text-center">
                <span class="text-3xl" aria-hidden="true">🦺</span><span class="text-sm font-semibold">{{ $entregaEpp ? 'Entrega de EPP' : 'Mis EPP recibidos' }}</span>
            </a>
            <a href="{{ $programa ? route('registros.create', 'capacitacion') : route('registros.index', 'capacitaciones') }}" class="card flex flex-col items-center gap-1 text-center">
                <span class="text-3xl" aria-hidden="true">🎓</span><span class="text-sm font-semibold">{{ $programa ? 'Capacitación' : 'Mis capacitaciones' }}</span>
            </a>
            @if($u->esRol('admin_sst', 'gerencia'))
                <a href="{{ route('sistema') }}" class="card flex flex-col items-center gap-1 text-center">
                    <span class="text-3xl" aria-hidden="true">📈</span><span class="text-sm font-semibold">Sistema de gestión</span>
                </a>
            @endif
            @if($yo)
                <a href="{{ route('registros.create', 'permiso') }}" class="card flex flex-col items-center gap-1 text-center">
                    <span class="text-3xl" aria-hidden="true">🗓️</span><span class="text-sm font-semibold">Pedir permiso</span>
                </a>
            @endif
        </div>
    @elseif($u->rol === 'gestion_humana')
        <div class="grid grid-cols-2 gap-2">
            <a href="{{ route('registros.index', 'permisos') }}" class="card flex flex-col items-center gap-1 text-center"><span class="text-3xl" aria-hidden="true">🗓️</span><span class="text-sm font-semibold">Permisos laborales</span></a>
            <a href="{{ route('ausentismo.index') }}" class="card flex flex-col items-center gap-1 text-center"><span class="text-3xl" aria-hidden="true">📊</span><span class="text-sm font-semibold">Ausentismo</span></a>
            <a href="{{ route('registros.create', 'capacitacion') }}" class="card flex flex-col items-center gap-1 text-center"><span class="text-3xl" aria-hidden="true">🎓</span><span class="text-sm font-semibold">Capacitación</span></a>
            <a href="{{ route('registros.create', 'epp') }}" class="card flex flex-col items-center gap-1 text-center"><span class="text-3xl" aria-hidden="true">🦺</span><span class="text-sm font-semibold">Entrega de EPP</span></a>
        </div>
    @endif

    @if($misFirmas->isNotEmpty())
        <section class="card ring-2 ring-amber-400">
            <h2 class="mb-2 font-semibold">Tienes {{ $misFirmas->count() }} {{ $misFirmas->count() === 1 ? 'documento' : 'documentos' }} por firmar</h2>
            @foreach($misFirmas as $f)
                <a href="{{ route('registros.show', $f->registro) }}" class="flex items-center justify-between border-t border-gray-100 py-2 text-sm">
                    <span>{{ $f->registro->titulo() }}@if($f->rol === 'Asistente') · {{ $f->registro->valor('tema') }}@else · {{ $f->rol }}@endif</span>
                    <span class="shrink-0 text-marca-600">{{ $f->rol === 'Asistente' ? 'Confirmar asistencia →' : 'Firmar →' }}</span>
                </a>
            @endforeach
        </section>
    @endif

    <a href="{{ route('eventos.create') }}" class="card flex items-center justify-between gap-2 bg-red-50 text-red-800 ring-red-200">
        <span class="font-semibold">⚠️ Reportar incidente, accidente o condición insegura</span><span aria-hidden="true">→</span>
    </a>

    @if($eventosAbiertos->isNotEmpty())
        <section class="card ring-2 ring-red-300">
            <h2 class="mb-2 font-semibold">Eventos por gestionar</h2>
            @foreach($eventosAbiertos as $e)
                <a href="{{ route('eventos.show', $e) }}" class="flex items-center justify-between gap-2 border-t border-gray-100 py-2 text-sm">
                    <span>{{ \App\Models\Evento::TIPOS[$e->tipo] }}@if($e->trabajador) · {{ $e->trabajador->nombre }}@endif · {{ $e->ocurrido_at->format('d/m') }}</span>
                    <span class="shrink-0 text-xs {{ ($e->esAccidente() && !$e->furat_at && $e->furatLimite()->isPast()) || (!$e->investigado_at && $e->tipo !== 'condicion' && $e->investigacionLimite()->isPast()) ? 'text-red-700' : 'text-amber-700' }}">
                        {{ $e->esAccidente() && !$e->furat_at ? 'FURAT hasta '.$e->furatLimite()->format('d/m') : ($e->tipo !== 'condicion' && !$e->investigado_at ? 'Investigar hasta '.$e->investigacionLimite()->format('d/m') : 'Cerrar acciones') }}</span>
                </a>
            @endforeach
        </section>
    @endif

    @if($porLeer->isNotEmpty())
        <section class="card ring-2 ring-amber-400">
            <h2 class="mb-2 font-semibold">Tienes {{ $porLeer->count() }} {{ $porLeer->count() === 1 ? 'documento' : 'documentos' }} por leer</h2>
            @foreach($porLeer as $d)
                <a href="{{ route('documentos.show', $d) }}" class="flex items-center justify-between border-t border-gray-100 py-2 text-sm">
                    <span>{{ $d->codigo }} · {{ $d->nombre }}</span><span class="text-marca-600">Leer →</span>
                </a>
            @endforeach
        </section>
    @endif

    @isset($vehiculosActivos)
        <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
            <div class="card"><p class="text-xs text-gray-500">Preoperacionales hoy</p><p class="text-2xl font-bold">{{ $preopsHoy }} <span class="text-base font-normal text-gray-500">/ {{ $vehiculosActivos }}</span></p></div>
            <div class="card {{ $noAptosHoy->isNotEmpty() ? 'bg-red-50 ring-red-200' : '' }}"><p class="text-xs text-gray-500">Vehículos no aptos hoy</p><p class="text-2xl font-bold {{ $noAptosHoy->isNotEmpty() ? 'text-red-700' : '' }}">{{ $noAptosHoy->count() }}</p></div>
            <div class="card"><p class="text-xs text-gray-500">Por aprobar</p><p class="text-2xl font-bold">{{ $pendientes->count() }}</p><p class="text-xs text-gray-500">{{ $sinFirmas }} esperando firmas</p></div>
            <div class="card"><p class="text-xs text-gray-500">Trabajos en ejecución</p><p class="text-2xl font-bold">{{ $abiertos }}</p></div>
        </div>

        @isset($indicadores)
            <a href="{{ route('indicadores.index') }}" class="card block hover:ring-2 hover:ring-marca-600">
                <h2 class="mb-2 font-semibold">Indicadores del SG-SST · {{ \App\Support\Indicadores::MESES[now()->month] }} {{ now()->year }}</h2>
                <div class="grid grid-cols-2 gap-2 md:grid-cols-3">
                    @foreach(\App\Support\Indicadores::NOMBRES as $k => [$nombre])
                        <div><p class="text-xs text-gray-500">{{ $nombre }}</p><p class="text-lg font-bold">{{ number_format($indicadores[$k], 2, ',', '.') }}</p></div>
                    @endforeach
                </div>
                <p class="mt-2 text-sm text-marca-600">Ver tendencia →</p>
            </a>
        @endisset

        @if($noAptosHoy->isNotEmpty())
            <section class="card">
                <h2 class="mb-2 font-semibold text-red-800">Vehículos que no deben operar hoy</h2>
                @foreach($noAptosHoy as $r)
                    <a href="{{ route('registros.show', $r) }}" class="block border-t border-gray-100 py-2 text-sm">
                        <b>{{ $r->vehiculo?->placa }}</b> · {{ collect($r->alertas)->where('critico', true)->pluck('label')->implode(', ') }}
                    </a>
                @endforeach
            </section>
        @endif

        @if($pendientes->isNotEmpty() && $u->esRol('supervisor', 'admin_sst'))
            <section class="card">
                <h2 class="mb-2 font-semibold">Pendientes de tu aprobación</h2>
                @foreach($pendientes as $r)
                    <a href="{{ route('registros.show', $r) }}" class="flex justify-between border-t border-gray-100 py-2 text-sm">
                        <span>{{ $r->titulo() }} · {{ $r->valor('ubicacion') }}</span><span class="text-gray-500">{{ $r->created_at->diffForHumans() }}</span>
                    </a>
                @endforeach
            </section>
        @endif

        <section class="card">
            <h2 class="mb-2 font-semibold">Vencimientos en los próximos 30 días</h2>
            @forelse($vencimientos as $v)
                <a href="{{ $v['url'] }}" class="flex justify-between border-t border-gray-100 py-2 text-sm">
                    <span>{{ $v['quien'] }} · {{ $v['doc'] }}</span>
                    <span class="{{ $v['fecha']->endOfDay()->isPast() ? 'font-semibold text-red-700' : 'text-amber-700' }}">
                        {{ $v['fecha']->endOfDay()->isPast() ? 'Vencido' : 'Vence' }} {{ $v['fecha']->format('d/m/Y') }}</span>
                </a>
            @empty
                <p class="text-sm text-gray-500">Nada vence en los próximos 30 días.</p>
            @endforelse
        </section>

        <section class="card">
            <h2 class="mb-3 font-semibold">Registros de los últimos 7 días</h2>
            @php
                $dias = collect(range(6, 0))->map(fn ($d) => today()->subDays($d));
                $tipos = ['preop' => ['Preoperacionales', 'bg-marca-600'], 'ats' => ['ATS', 'bg-teal-500'], 'alturas' => ['Alturas', 'bg-amber-500']];
                $porDia = $semana->groupBy(fn ($s) => \Illuminate\Support\Carbon::parse($s->dia)->toDateString());
                $max = max(1, $porDia->map->sum('total')->max() ?? 1);
            @endphp
            <div class="flex h-32 items-end gap-2" role="img" aria-label="Registros por día">
                @foreach($dias as $d)
                    @php $filas = $porDia[$d->toDateString()] ?? collect(); @endphp
                    <div class="flex flex-1 flex-col items-center gap-1">
                        <div class="flex w-full flex-col-reverse overflow-hidden rounded" style="height: {{ round(100 * $filas->sum('total') / $max) }}px">
                            @foreach($tipos as $k => [$l, $color])
                                @php $n = $filas->filter(fn ($s) => str_starts_with($s->clave, $k))->sum('total'); @endphp
                                @if($n)<div class="{{ $color }}" style="flex: {{ $n }}" title="{{ $l }}: {{ $n }}"></div>@endif
                            @endforeach
                        </div>
                        <span class="text-xs text-gray-500">{{ $d->translatedFormat('D') }}</span>
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex gap-3 text-xs text-gray-600">
                @foreach($tipos as [$l, $color])<span class="flex items-center gap-1"><span class="h-2.5 w-2.5 rounded-sm {{ $color }}"></span>{{ $l }}</span>@endforeach
            </div>
        </section>
    @endisset

    @if($misRegistros->isNotEmpty())
        <section class="card">
            <h2 class="mb-2 font-semibold">Mis últimos registros</h2>
            @foreach($misRegistros as $r)
                <a href="{{ route('registros.show', $r) }}" class="flex items-center justify-between border-t border-gray-100 py-2 text-sm">
                    <span>{{ $r->vehiculo?->placa ? $r->vehiculo->placa.' · ' : '' }}{{ $r->titulo() }}<span class="block text-xs text-gray-500">{{ $r->created_at->format('d/m/Y g:i a') }}</span></span>
                    <span class="flex flex-col items-end gap-1">@include('partials.estado', ['r' => $r])</span>
                </a>
            @endforeach
        </section>
    @endif
</div>
@endsection
