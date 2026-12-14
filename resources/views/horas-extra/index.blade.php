@extends('layouts.app')
@section('titulo', 'Horas extra')
@section('contenido')
@php
    use App\Models\HoraExtra;
    use App\Support\Recargos;
    $colores = ['pendiente' => 'bg-blue-100 text-blue-800', 'aprobada' => 'bg-green-100 text-green-800', 'rechazada' => 'bg-red-100 text-red-800'];
    $q = array_filter(request()->only(['desde', 'hasta', 'trabajador', 'estado']), fn ($v) => $v !== null && $v !== '');
    [$qa1, $qa2] = \App\Support\Novedades::quincena($desde->copy()->subDay());
    [$qs1, $qs2] = \App\Support\Novedades::quincena($hasta->copy()->addDay());
    $abiertas = $horas->where('estado', '!=', 'aprobada');
@endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold">Horas extra</h1>
        <div class="flex gap-2">
            <a href="{{ route('nomina.index', array_intersect_key($q, array_flip(['desde', 'hasta', 'trabajador']))) }}" class="btn btn-sec">Novedades de nómina</a>
            @if($puede)<a href="{{ route('horas-extra.create') }}" class="btn btn-primario">+ Registrar</a>@endif
        </div>
    </div>

    <form class="card grid grid-cols-2 gap-2 text-sm md:grid-cols-4">
        <label>Desde<input type="date" name="desde" value="{{ $desde->toDateString() }}" class="campo w-full"></label>
        <label>Hasta<input type="date" name="hasta" value="{{ $hasta->toDateString() }}" class="campo w-full"></label>
        <label>Trabajador
            <select name="trabajador" class="campo w-full">
                <option value="">Todos</option>
                @foreach($trabajadores as $id => $n)<option value="{{ $id }}" @selected((string) ($filtros['trabajador'] ?? '') === (string) $id)>{{ $n }}</option>@endforeach
            </select>
        </label>
        <label>Estado
            <select name="estado" class="campo w-full">
                <option value="">Todos</option>
                @foreach(HoraExtra::ESTADOS as $k => $l)<option value="{{ $k }}" @selected(($filtros['estado'] ?? '') === $k)>{{ $l }}</option>@endforeach
            </select>
        </label>
        <div class="flex items-end"><button class="btn btn-primario w-full">Filtrar</button></div>
        <div class="flex flex-wrap items-center gap-3" style="grid-column: 1 / -1">
            <a class="text-marca-600 underline" href="{{ route('horas-extra.index', ['desde' => $qa1->toDateString(), 'hasta' => $qa2->toDateString()] + array_diff_key($q, ['desde' => 1, 'hasta' => 1])) }}">← Quincena anterior</a>
            <a class="text-marca-600 underline" href="{{ route('horas-extra.index', array_diff_key($q, ['desde' => 1, 'hasta' => 1])) }}">Quincena actual</a>
            <a class="text-marca-600 underline" href="{{ route('horas-extra.index', ['desde' => $qs1->toDateString(), 'hasta' => $qs2->toDateString()] + array_diff_key($q, ['desde' => 1, 'hasta' => 1])) }}">Quincena siguiente →</a>
        </div>
    </form>
    <p class="text-xs text-gray-500">Período {{ $desde->format('d/m/Y') }} a {{ $hasta->format('d/m/Y') }}.</p>

    <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
        @foreach(HoraExtra::ESTADOS as $k => $l)
            <div class="card"><p class="text-xs text-gray-500">{{ $l }}</p><p class="text-2xl font-bold">{{ Recargos::horas($horas->where('estado', $k)->sum('horas')) ?: '0' }} h</p>
                <p class="text-xs text-gray-500">{{ $horas->where('estado', $k)->count() }} registros</p></div>
        @endforeach
        <div class="card"><p class="text-xs text-gray-500">Trabajadores</p><p class="text-2xl font-bold">{{ $horas->pluck('trabajador_id')->unique()->count() }}</p></div>
    </div>

    @if($puede && $abiertas->isNotEmpty())
        <form id="aprobar-lote" method="POST" action="{{ route('horas-extra.aprobar') }}" class="card flex flex-wrap items-center justify-between gap-2 text-sm"
              x-data="{ todas(v) { document.querySelectorAll('input[form=aprobar-lote]').forEach(c => c.checked = v) } }">
            @csrf
            <span>Marca los registros revisados y apruébalos para que pasen a nómina.</span>
            <span class="flex gap-2">
                <button type="button" class="btn btn-sec" @click="todas(true)">Marcar todos</button>
                <button class="btn btn-ok">Aprobar marcados</button>
            </span>
        </form>
    @endif

    <div class="space-y-2">
        @forelse($horas as $h)
            <div class="card space-y-1 text-sm" x-data="{ rechazo: false }">
                <div class="flex items-start justify-between gap-3">
                    <label class="flex min-w-0 items-start gap-3">
                        @if($puede && $h->estado !== 'aprobada')
                            <input type="checkbox" name="ids[]" value="{{ $h->id }}" form="aprobar-lote" class="mt-1 h-5 w-5 rounded" aria-label="Marcar para aprobar">
                        @endif
                        <span class="min-w-0">
                            <span class="block font-medium">{{ $h->trabajador->nombre }} <span class="text-gray-500">· {{ $h->trabajador->cargo }}</span></span>
                            <span class="block text-xs text-gray-500">{{ ucfirst($h->fecha->locale('es')->isoFormat('ddd D [de] MMM YYYY')) }} · {{ $h->hora_inicio }} a {{ $h->hora_fin }}@if($h->pasaMedianoche()) (día siguiente)@endif</span>
                            <span class="block">{{ $h->actividad }}</span>
                        </span>
                    </label>
                    <div class="flex shrink-0 flex-col items-end gap-1">
                        <span class="text-lg font-bold">{{ Recargos::horas($h->horas) }} h</span>
                        <span class="chip {{ $colores[$h->estado] }}">{{ HoraExtra::ESTADOS[$h->estado] }}</span>
                    </div>
                </div>
                <p class="text-xs text-gray-600">{{ $h->reparto() }}</p>
                <p class="text-xs text-gray-500">Registró {{ $h->user->name }} el {{ $h->created_at->format('d/m/Y') }}
                    @if($h->aprobador) · {{ $h->estado === 'rechazada' ? 'Rechazó' : 'Aprobó' }} {{ $h->aprobador->name }} el {{ $h->aprobado_at->format('d/m/Y') }}@endif</p>
                @if($h->observaciones)<p class="text-xs text-gray-600">Observaciones: {{ $h->observaciones }}</p>@endif
                @if($h->estado === 'rechazada')<p class="text-xs text-red-700">Motivo del rechazo: {{ $h->motivo_rechazo }}</p>@endif
                @if($puede)
                    <div class="flex flex-wrap gap-3 pt-1 text-sm">
                        @if($h->editable())
                            <a class="text-marca-600 underline" href="{{ route('horas-extra.edit', $h) }}">Editar</a>
                            @if($h->estado === 'pendiente')<button type="button" class="text-red-700 underline" @click="rechazo = !rechazo">Rechazar</button>@endif
                            <form method="POST" action="{{ route('horas-extra.destroy', $h) }}" onsubmit="return confirm('¿Eliminar este registro de horas extra?')">@csrf @method('DELETE')
                                <button class="text-gray-600 underline">Eliminar</button></form>
                        @else
                            <form method="POST" action="{{ route('horas-extra.reabrir', $h) }}">@csrf<button class="text-gray-600 underline">Volver a pendiente para corregir</button></form>
                        @endif
                    </div>
                    <form x-show="rechazo" x-cloak method="POST" action="{{ route('horas-extra.rechazar', $h) }}" class="flex gap-2 pt-1">@csrf
                        <input name="motivo" required maxlength="500" class="campo" placeholder="Motivo del rechazo" aria-label="Motivo del rechazo">
                        <button class="btn btn-peligro">Rechazar</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="card text-center text-gray-500">No hay horas extra registradas en este período.</p>
        @endforelse
    </div>
    @php $p = Recargos::porcentajes($hasta); @endphp
    <p class="text-xs text-gray-500">El tipo de cada hora se calcula con la hora de inicio y fin: nocturna de {{ Recargos::inicioNocturna($hasta) - 12 }}:00 p. m. a 6:00 a. m.; dominical o festiva si cae en domingo o festivo de Colombia.
        Recargos vigentes: diurna {{ $p['diurnas'] }} %, nocturna {{ $p['nocturnas'] }} %, dominical o festiva diurna {{ $p['diurnas_festivo'] }} % y nocturna {{ $p['nocturnas_festivo'] }} % (Ley 2466 de 2025).</p>
</div>
@endsection
