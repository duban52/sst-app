@extends('layouts.app')
@section('titulo', $reportes[$reporte])
@section('contenido')
@php
    use App\Support\Cumplimiento;
    $q = array_filter(request()->only(['desde', 'hasta', 'trabajador', 'jornada', 'vehiculo_tipo', 'tipo', 'festivos', 'solo_sin']), fn ($v) => $v !== null && $v !== '');
    $colores = ['ok' => 'bg-green-100 text-green-800', 'no_apto' => 'bg-amber-200 text-amber-900 font-bold', 'falta' => 'bg-red-600 text-white font-bold',
        'incapacidad' => 'bg-blue-100 text-blue-800', 'permiso' => 'bg-gray-200 text-gray-800', 'no_laboral' => 'bg-gray-100 text-gray-400',
        'sin_asignar' => 'bg-white', 'hoy' => 'bg-gray-50 text-gray-500 ring-1 ring-gray-300', 'futuro' => 'bg-white'];
@endphp
<div class="space-y-4">
    <h1 class="text-xl font-bold">Reportes de cumplimiento</h1>

    @if(count($reportes) > 1)
        <nav class="flex gap-1 overflow-x-auto text-sm" aria-label="Reportes">
            @foreach($reportes as $k => $nombre)
                <a href="{{ route('reportes.index', [$k] + $q) }}" class="whitespace-nowrap rounded-lg px-3 py-2 {{ $k === $reporte ? 'bg-marca-600 font-semibold text-white' : 'bg-white ring-1 ring-gray-200 hover:bg-gray-50' }}">{{ $nombre }}</a>
            @endforeach
        </nav>
    @endif

    <form class="card grid grid-cols-2 gap-2 text-sm md:grid-cols-4">
        <label>Desde<input type="date" name="desde" value="{{ $desde->toDateString() }}" class="campo w-full"></label>
        <label>Hasta<input type="date" name="hasta" value="{{ $hasta->toDateString() }}" class="campo w-full"></label>
        <label>Trabajador
            <select name="trabajador" class="campo w-full">
                <option value="">Todos</option>
                @foreach($trabajadores as $id => $n)<option value="{{ $id }}" @selected((string) ($filtros['trabajador'] ?? '') === (string) $id)>{{ $n }}</option>@endforeach
            </select>
        </label>
        @if($reporte === 'preoperacional')
            <label>Jornada
                <select name="jornada" class="campo w-full">
                    @foreach(Cumplimiento::JORNADAS as $k => $l)<option value="{{ $k }}" @selected(($filtros['jornada'] ?? 'lun-sab') === $k)>{{ $l }}</option>@endforeach
                </select>
            </label>
            <label>Vehículo
                <select name="vehiculo_tipo" class="campo w-full">
                    <option value="">Todos</option>
                    @foreach(\App\Models\Vehiculo::TIPOS as $k => $l)<option value="{{ $k }}" @selected(($filtros['vehiculo_tipo'] ?? '') === $k)>{{ $l }}</option>@endforeach
                </select>
            </label>
            <label>Festivos
                <select name="festivos" class="campo w-full">
                    <option value="1" @selected($filtros['festivos'])>No se exigen</option>
                    <option value="0" @selected(! $filtros['festivos'])>Se exigen</option>
                </select>
            </label>
        @else
            <label>Tipo de formato
                <select name="tipo" class="campo w-full">
                    <option value="">Todos</option>
                    @foreach($reporte === 'actividad' ? Cumplimiento::TIPOS_ACTIVIDAD : array_keys(\App\Http\Controllers\RegistroController::LISTAS) as $k)
                        <option value="{{ $k }}" @selected(($filtros['tipo'] ?? '') === $k)>{{ \App\Http\Controllers\RegistroController::LISTAS[$k] }}</option>
                    @endforeach
                </select>
            </label>
            @if($reporte === 'actividad')
                <label class="flex items-center gap-2"><input type="checkbox" name="solo_sin" value="1" @checked(! empty($filtros['solo_sin']))> Solo quienes no registran nada</label>
            @endif
        @endif
        <div class="flex items-end"><button class="btn btn-primario w-full">Filtrar</button></div>
    </form>
    <p class="text-xs text-gray-500">Período {{ $desde->format('d/m/Y') }} a {{ $hasta->format('d/m/Y') }} (máximo {{ Cumplimiento::MAX_DIAS }} días por consulta).</p>

    @include('partials.exportar', ['excel' => route('reportes.exportar', [$reporte, 'excel'] + $q), 'pdf' => route('reportes.exportar', [$reporte, 'pdf'] + $q)])

    @if($reporte === 'preoperacional')
        @php $t = $datos['totales']; @endphp
        <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
            <div class="card"><p class="text-xs text-gray-500">Cumplimiento</p><p class="text-2xl font-bold">{{ $t['pct'] === null ? '—' : number_format($t['pct'], 1, ',', '.').'%' }}</p>
                <p class="text-xs text-gray-500">{{ $t['cumplidos'] }} de {{ $t['exigidos'] }} días exigidos</p></div>
            <div class="card"><p class="text-xs text-gray-500">Días sin preoperacional</p><p class="text-2xl font-bold {{ $t['faltas'] ? 'text-red-700' : '' }}">{{ $t['faltas'] }}</p>
                <p class="text-xs text-gray-500">{{ $t['trabajadores'] }} conductores con vehículo asignado</p></div>
            <div class="card"><p class="text-xs text-gray-500">Justificados</p><p class="text-2xl font-bold">{{ $t['justificados'] }}</p><p class="text-xs text-gray-500">incapacidad o permiso</p></div>
            <div class="card"><p class="text-xs text-gray-500">Resultados NO APTO</p><p class="text-2xl font-bold {{ $t['no_aptos'] ? 'text-amber-700' : '' }}">{{ $t['no_aptos'] }}</p></div>
        </div>
        <p class="text-xs text-gray-500">Deben llenarlo los trabajadores activos que figuran como conductor de un vehículo activo. Cuenta el preoperacional que hizo o firmó como conductor ese día, de cualquier vehículo.
            Jornada: {{ $t['jornada'] }}{{ $t['festivos'] ? ', sin festivos' : ', con festivos' }}.</p>

        <section class="card overflow-x-auto p-0">
            <table class="text-xs">
                <thead>
                    <tr class="bg-gray-50 text-gray-500">
                        <th class="sticky left-0 z-10 bg-gray-50 px-3 py-2 text-left">Trabajador</th>
                        @foreach($datos['dias'] as $d)
                            <th class="px-1 py-2 text-center font-normal {{ \App\Support\Festivos::es($d) || $d->isSunday() ? 'text-red-600' : '' }}" title="{{ $d->locale('es')->isoFormat('dddd D [de] MMMM') }}">
                                {{ mb_substr($d->locale('es')->minDayName, 0, 2) }}<br>{{ $d->format('d') }}</th>
                        @endforeach
                        <th class="px-2 py-2 text-right">Faltas</th><th class="px-2 py-2 text-right">%</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($datos['filas'] as $f)
                        <tr>
                            <td class="sticky left-0 z-10 whitespace-nowrap bg-white px-3 py-1.5"><span class="font-medium">{{ $f['trabajador']->nombre }}</span><br><span class="text-gray-500">{{ $f['placas'] }}</span></td>
                            @foreach($f['dias'] as $k => $e)
                                <td class="p-0.5 text-center"><span class="inline-flex h-6 w-6 items-center justify-center rounded {{ $colores[$e] }}" title="{{ \Illuminate\Support\Carbon::parse($k)->format('d/m') }}: {{ Cumplimiento::ESTADOS[$e][1] }}">{{ Cumplimiento::ESTADOS[$e][0] }}</span></td>
                            @endforeach
                            <td class="px-2 text-right font-semibold {{ $f['faltas'] ? 'text-red-700' : '' }}">{{ $f['faltas'] }}</td>
                            <td class="px-2 text-right">{{ $f['pct'] === null ? '—' : number_format($f['pct'], 0) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $datos['dias']->count() + 3 }}" class="px-3 py-4 text-center text-gray-500">No hay conductores con vehículo asignado para este filtro. Asigna el conductor en la hoja de cada vehículo.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
        <div class="flex flex-wrap gap-3 text-xs text-gray-600">
            @foreach(Cumplimiento::ESTADOS as $k => [$s, $l])
                @if($s !== '')<span class="flex items-center gap-1"><span class="inline-flex h-5 w-5 items-center justify-center rounded {{ $colores[$k] }}">{{ $s }}</span>{{ $l }}</span>@endif
            @endforeach
        </div>

        <section class="card">
            <h2 class="mb-2 font-semibold">Días sin preoperacional ({{ $datos['detalle']->count() }})</h2>
            <p class="mb-2 text-xs text-gray-500">Este es el detalle que se usa, por ejemplo, para el descuento del auxilio de rodamiento. Ya descuenta incapacidades y permisos aprobados por días.</p>
            @forelse($datos['detalle']->take(300) as $x)
                <div class="flex justify-between gap-2 border-t border-gray-100 py-1.5 text-sm">
                    <span>{{ $x['trabajador']->nombre }} <span class="text-gray-500">· {{ $x['trabajador']->cedula }}</span></span>
                    <span class="shrink-0 text-gray-600">{{ ucfirst($x['fecha']->locale('es')->isoFormat('ddd D MMM')) }} · {{ $x['placas'] }}</span>
                </div>
            @empty
                <p class="text-sm text-gray-500">Nadie dejó de llenar el preoperacional en este período.</p>
            @endforelse
            @if($datos['detalle']->count() > 300)<p class="mt-2 text-xs text-gray-500">Se muestran 300; el Excel trae todos.</p>@endif
        </section>

    @elseif($reporte === 'actividad')
        <p class="text-xs text-gray-500">Cuenta los formatos que cada trabajador activo diligenció o en los que figura como firmante, creados en el período. «Firmas pendientes»: formatos abiertos donde aún falta su firma.</p>
        <section class="card overflow-x-auto p-0">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs text-gray-500">
                    <tr><th class="px-3 py-2">Trabajador</th>@foreach($datos['tipos'] as $n)<th class="px-2 py-2 text-right">{{ $n }}</th>@endforeach<th class="px-2 py-2 text-right">Total</th><th class="px-3 py-2 text-right">Firmas pendientes</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($datos['filas'] as $f)
                        <tr>
                            <td class="px-3 py-2"><span class="font-medium">{{ $f['trabajador']->nombre }}</span><br><span class="text-xs text-gray-500">{{ $f['trabajador']->cargo }}</span></td>
                            @foreach($f['conteo'] as $n)<td class="px-2 py-2 text-right {{ $n ? '' : 'text-gray-300' }}">{{ $n }}</td>@endforeach
                            <td class="px-2 py-2 text-right font-semibold {{ $f['total'] ? '' : 'text-red-700' }}">{{ $f['total'] }}</td>
                            <td class="px-3 py-2 text-right {{ $f['pendientes'] ? 'font-semibold text-amber-700' : 'text-gray-300' }}">{{ $f['pendientes'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($datos['tipos']) + 3 }}" class="px-3 py-4 text-center text-gray-500">Sin trabajadores para este filtro.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

    @else
        <p class="text-xs text-gray-500">Formatos creados en el período que necesitan una acción: firmas o aprobación pendientes, rechazados, preoperacionales NO APTO y permisos de alturas sin cerrar.</p>
        <div class="space-y-2">
            @forelse($datos as $p)
                @php $r = $p['registro']; @endphp
                <a href="{{ route('registros.show', $r) }}" class="card flex items-center justify-between gap-3 hover:ring-marca-600">
                    <div class="min-w-0">
                        <p class="truncate font-medium">@if($r->vehiculo){{ $r->vehiculo->placa }} · @endif{{ $r->titulo() }}</p>
                        <p class="text-xs text-gray-500">No. {{ $r->id }} · {{ ($r->diligenciado_at ?? $r->created_at)->format('d/m/Y g:i a') }} · {{ $r->user->name }}</p>
                        <p class="text-xs text-amber-800">{{ $p['novedad'] }}</p>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1">@include('partials.estado', ['r' => $r])</div>
                </a>
            @empty
                <p class="card text-center text-gray-500">No hay registros pendientes en este período.</p>
            @endforelse
        </div>
    @endif
</div>
@endsection
