@extends('layouts.app')
@section('titulo', 'Novedades de nómina')
@section('contenido')
@php
    use App\Models\HoraExtra;
    use App\Models\Incapacidad;
    use App\Support\Recargos;
    $q = array_filter(['desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString(), 'trabajador' => $trabajador]);
    [$qa1, $qa2] = \App\Support\Novedades::quincena($desde->copy()->subDay());
    [$qs1, $qs2] = \App\Support\Novedades::quincena($hasta->copy()->addDay());
    $sinT = array_filter(['trabajador' => $trabajador]);
    $pct = $datos['porcentajes'];
    $cortos = ['diurnas' => 'Diurna', 'nocturnas' => 'Nocturna', 'diurnas_festivo' => 'Dom./fest. diurna', 'nocturnas_festivo' => 'Dom./fest. nocturna'];
    $h = fn ($v) => $v ? Recargos::horas($v) : '';
@endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold">Novedades de nómina</h1>
        <a href="{{ route('horas-extra.index', $q) }}" class="btn btn-sec">Horas extra</a>
    </div>

    <form class="card grid grid-cols-2 gap-2 text-sm md:grid-cols-4">
        <label>Desde<input type="date" name="desde" value="{{ $desde->toDateString() }}" class="campo w-full"></label>
        <label>Hasta<input type="date" name="hasta" value="{{ $hasta->toDateString() }}" class="campo w-full"></label>
        <label>Trabajador
            <select name="trabajador" class="campo w-full">
                <option value="">Todos</option>
                @foreach($trabajadores as $id => $n)<option value="{{ $id }}" @selected((string) $trabajador === (string) $id)>{{ $n }}</option>@endforeach
            </select>
        </label>
        <div class="flex items-end"><button class="btn btn-primario w-full">Consultar</button></div>
        <div class="flex flex-wrap gap-3" style="grid-column: 1 / -1">
            <a class="text-marca-600 underline" href="{{ route('nomina.index', ['desde' => $qa1->toDateString(), 'hasta' => $qa2->toDateString()] + $sinT) }}">← Quincena anterior</a>
            <a class="text-marca-600 underline" href="{{ route('nomina.index', $sinT) }}">Quincena actual</a>
            <a class="text-marca-600 underline" href="{{ route('nomina.index', ['desde' => $qs1->toDateString(), 'hasta' => $qs2->toDateString()] + $sinT) }}">Quincena siguiente →</a>
            <a class="text-marca-600 underline" href="{{ route('nomina.index', ['desde' => $desde->copy()->startOfMonth()->toDateString(), 'hasta' => $desde->copy()->endOfMonth()->toDateString()] + $sinT) }}">Mes completo</a>
        </div>
    </form>
    <p class="text-xs text-gray-500">Período {{ $desde->format('d/m/Y') }} a {{ $hasta->format('d/m/Y') }}.</p>

    @include('partials.exportar', ['excel' => route('nomina.exportar', ['excel'] + $q), 'pdf' => route('nomina.exportar', ['pdf'] + $q)])

    @if($datos['horas_pendientes'])
        <div class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200" role="status">
            Hay {{ $datos['horas_pendientes'] }} {{ $datos['horas_pendientes'] === 1 ? 'registro' : 'registros' }} de horas extra sin aprobar en este período: no se cuentan aquí.
            <a class="underline" href="{{ route('horas-extra.index', $q + ['estado' => 'pendiente']) }}">Revisarlos y aprobarlos</a>
        </div>
    @endif

    <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
        <div class="card"><p class="text-xs text-gray-500">Horas extra aprobadas</p><p class="text-2xl font-bold">{{ Recargos::horas($datos['totales']['horas']) ?: '0' }} h</p>
            <p class="text-xs text-gray-500">{{ $datos['horas']->pluck('trabajador_id')->unique()->count() }} trabajadores</p></div>
        <div class="card"><p class="text-xs text-gray-500">Permisos</p><p class="text-2xl font-bold">{{ $datos['permisos']->where('aprobado', true)->count() }}</p>
            <p class="text-xs text-gray-500">aprobados · {{ $datos['permisos']->where('aprobado', false)->count() }} en trámite</p></div>
        <div class="card"><p class="text-xs text-gray-500">Días de incapacidad</p><p class="text-2xl font-bold">{{ $datos['incapacidades']->sum('dias') }}</p>
            <p class="text-xs text-gray-500">{{ $datos['incapacidades']->count() }} incapacidades</p></div>
        <div class="card"><p class="text-xs text-gray-500">Trabajadores con novedad</p><p class="text-2xl font-bold">{{ $datos['resumen']->count() }}</p></div>
    </div>

    <section class="card overflow-x-auto p-0">
        <h2 class="px-3 pt-3 font-semibold">Resumen por trabajador</h2>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left text-xs text-gray-500">
                <tr>
                    <th class="px-3 py-2">Trabajador</th>
                    @foreach($cortos as $k => $l)<th class="px-2 py-2 text-right">{{ $l }}<br>{{ $pct[$k] }} %</th>@endforeach
                    <th class="px-2 py-2 text-right">Total extra</th>
                    <th class="px-2 py-2 text-right">Permiso remunerado</th>
                    <th class="px-2 py-2 text-right">Permiso no remunerado</th>
                    <th class="px-3 py-2 text-right">Incapacidad</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($datos['resumen'] as $f)
                    <tr>
                        <td class="px-3 py-2"><span class="font-medium">{{ $f['trabajador']->nombre }}</span><br><span class="text-xs text-gray-500">CC {{ $f['trabajador']->cedula }} · {{ $f['trabajador']->cargo }}</span>
                            @if($f['nota'])<br><span class="text-xs text-amber-700">{{ $f['nota'] }}</span>@endif</td>
                        @foreach($cortos as $k => $l)<td class="px-2 py-2 text-right">{{ $h($f['tipos'][$k]) }}</td>@endforeach
                        <td class="px-2 py-2 text-right font-semibold">{{ $h($f['total_extra']) }}</td>
                        <td class="px-2 py-2 text-right">{{ collect([$f['permiso_rem_dias'] ? $f['permiso_rem_dias'].' d' : null, $f['permiso_rem_horas'] ? $h($f['permiso_rem_horas']).' h' : null])->filter()->implode(' + ') }}</td>
                        <td class="px-2 py-2 text-right">{{ collect([$f['permiso_norem_dias'] ? $f['permiso_norem_dias'].' d' : null, $f['permiso_norem_horas'] ? $h($f['permiso_norem_horas']).' h' : null])->filter()->implode(' + ') }}</td>
                        <td class="px-3 py-2 text-right">{{ $f['incapacidad_dias'] ? $f['incapacidad_dias'].' d' : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-3 py-4 text-center text-gray-500">No hay novedades en este período.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section class="card">
        <h2 class="mb-2 font-semibold">Horas extra aprobadas ({{ $datos['horas']->count() }})</h2>
        @forelse($datos['horas'] as $x)
            <div class="flex justify-between gap-2 border-t border-gray-100 py-1.5 text-sm">
                <span>{{ $x->trabajador->nombre }} <span class="text-gray-500">· {{ $x->actividad }}</span><br>
                    <span class="text-xs text-gray-500">{{ $x->reparto() }}</span></span>
                <span class="shrink-0 text-right text-gray-600">{{ ucfirst($x->fecha->locale('es')->isoFormat('ddd D MMM')) }} · {{ $x->hora_inicio }} a {{ $x->hora_fin }}<br><b>{{ Recargos::horas($x->horas) }} h</b></span>
            </div>
        @empty
            <p class="text-sm text-gray-500">No hay horas extra aprobadas en este período.</p>
        @endforelse
    </section>

    <section class="card">
        <h2 class="mb-2 font-semibold">Permisos laborales ({{ $datos['permisos']->count() }})</h2>
        @forelse($datos['permisos'] as $p)
            <a href="{{ route('registros.show', $p['registro']) }}" class="flex justify-between gap-2 border-t border-gray-100 py-1.5 text-sm">
                <span>{{ $p['trabajador']?->nombre ?? '—' }} <span class="text-gray-500">· {{ $p['motivo'] }}</span><br>
                    <span class="text-xs {{ $p['aprobado'] ? 'text-gray-500' : 'text-amber-700' }}">{{ $p['estado'] }} · {{ $p['remunerado'] === 'No' ? 'no remunerado' : ($p['remunerado'] === 'Si' ? 'remunerado' : 'remuneración sin definir') }}@if($p['cruza_extras'] === 'Si') · se cruza con horas extra @endif</span></span>
                <span class="shrink-0 text-right text-gray-600">{{ $p['fecha'] }}<br><b>{{ $p['modalidad'] === 'Horas' ? Recargos::horas($p['horas']).' h' : $p['dias'].' d' }}</b></span>
            </a>
        @empty
            <p class="text-sm text-gray-500">No hay permisos en este período.</p>
        @endforelse
        <p class="mt-2 text-xs text-gray-500">En el resumen solo suman los permisos aprobados. Si la remuneración no se definió, se toma como remunerado.</p>
    </section>

    <section class="card">
        <h2 class="mb-2 font-semibold">Incapacidades ({{ $datos['incapacidades']->count() }})</h2>
        @forelse($datos['incapacidades'] as $x)
            <div class="flex justify-between gap-2 border-t border-gray-100 py-1.5 text-sm">
                <span>{{ $x['trabajador']?->nombre }} <span class="text-gray-500">· {{ Incapacidad::ORIGENES[$x['incapacidad']->origen] ?? $x['incapacidad']->origen }}@if($x['incapacidad']->prorroga) · prórroga @endif</span></span>
                <span class="shrink-0 text-right text-gray-600">{{ $x['incapacidad']->desde->format('d/m/Y') }} a {{ $x['incapacidad']->hasta->format('d/m/Y') }}<br><b>{{ $x['dias'] }} d en el período</b></span>
            </div>
        @empty
            <p class="text-sm text-gray-500">No hay incapacidades en este período.</p>
        @endforelse
    </section>

    <p class="text-xs text-gray-500">Recargos sobre el valor de la hora ordinaria{{ $datos['cambia_recargo'] ? ' (el recargo dominical cambia dentro de este período; se muestran los del último día)' : '' }}:
        extra diurna {{ $pct['diurnas'] }} %, extra nocturna {{ $pct['nocturnas'] }} %, extra dominical o festiva diurna {{ $pct['diurnas_festivo'] }} % y nocturna {{ $pct['nocturnas_festivo'] }} %. Jornada nocturna desde las {{ Recargos::inicioNocturna($hasta) - 12 }}:00 p. m. (Ley 2466 de 2025).</p>
</div>
@endsection
