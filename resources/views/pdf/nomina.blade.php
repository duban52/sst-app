{{-- Novedades de nómina a PDF: resumen por trabajador, horas extra (con las columnas del formato de horas extra), permisos e incapacidades. --}}
@extends('pdf.base')
@section('contenido')
@php
    use App\Models\Incapacidad;
    use App\Support\Recargos;
    $pct = $datos['porcentajes'];
    $cortos = ['diurnas' => 'Diurna', 'nocturnas' => 'Nocturna', 'diurnas_festivo' => 'Dom./fest. diurna', 'nocturnas_festivo' => 'Dom./fest. nocturna'];
    $h = fn ($v) => $v ? Recargos::horas($v) : '';
    $dh = fn ($d, $hr) => collect([$d ? $d.' d' : null, $hr ? Recargos::horas($hr).' h' : null])->filter()->implode(' + ');
@endphp
<p style="margin:6px 0 2px"><b>Período entre:</b> {{ $desde->format('d/m/Y') }} y {{ $hasta->format('d/m/Y') }} · <b>Elaborado por:</b> {{ $elaboro->name }}</p>
<p style="margin:0 0 6px"><b>Horas extra aprobadas:</b> {{ Recargos::horas($datos['totales']['horas']) ?: '0' }} h ·
    <b>Permisos aprobados:</b> {{ $datos['permisos']->where('aprobado', true)->count() }} ({{ $datos['permisos']->where('aprobado', false)->count() }} en trámite) ·
    <b>Días de incapacidad:</b> {{ $datos['incapacidades']->sum('dias') }}
    @if($datos['horas_pendientes']) · <span style="color:#b45309"><b>{{ $datos['horas_pendientes'] }} registros de horas extra sin aprobar no se incluyen</b></span>@endif</p>

<h2>Resumen por trabajador</h2>
<table class="datos">
    <thead><tr><th>Nº</th><th>Nombre</th><th>C.C.</th><th>Cargo</th>
        @foreach($cortos as $k => $l)<th style="text-align:right">{{ $l }} ({{ $pct[$k] }} %)</th>@endforeach
        <th style="text-align:right">Total extra</th><th style="text-align:right">Permiso remunerado</th><th style="text-align:right">Permiso no remunerado</th><th style="text-align:right">Incapacidad</th><th>Nota</th></tr></thead>
    <tbody>
    @forelse($datos['resumen'] as $i => $f)
        <tr><td>{{ $i + 1 }}</td><td>{{ $f['trabajador']->nombre }}</td><td>{{ $f['trabajador']->cedula }}</td><td>{{ $f['trabajador']->cargo }}</td>
            @foreach($cortos as $k => $l)<td style="text-align:right">{{ $h($f['tipos'][$k]) }}</td>@endforeach
            <td style="text-align:right"><b>{{ $h($f['total_extra']) }}</b></td>
            <td style="text-align:right">{{ $dh($f['permiso_rem_dias'], $f['permiso_rem_horas']) }}</td>
            <td style="text-align:right">{{ $dh($f['permiso_norem_dias'], $f['permiso_norem_horas']) }}</td>
            <td style="text-align:right">{{ $f['incapacidad_dias'] ? $f['incapacidad_dias'].' d' : '' }}</td><td>{{ $f['nota'] }}</td></tr>
    @empty
        <tr><td colspan="13">No hay novedades en este período.</td></tr>
    @endforelse
    @if($datos['resumen']->isNotEmpty())
        <tr style="font-weight:bold"><td colspan="4">Total</td>
            @foreach($cortos as $k => $l)<td style="text-align:right">{{ $h($datos['totales'][$k]) }}</td>@endforeach
            <td style="text-align:right">{{ $h($datos['totales']['horas']) }}</td><td colspan="4"></td></tr>
    @endif
    </tbody>
</table>

<h2>Horas extra ({{ $datos['horas']->count() }})</h2>
<table class="datos">
    <thead><tr><th>Nº</th><th>Nombre</th><th>C.C.</th><th>Cargo</th><th>Fecha de hora extra</th><th>Horario</th><th>Actividad realizada</th><th style="text-align:right">Cantidad de horas</th><th>Tipo</th><th>Aprobó</th></tr></thead>
    <tbody>
    @forelse($datos['horas'] as $i => $x)
        <tr><td>{{ $i + 1 }}</td><td>{{ $x->trabajador->nombre }}</td><td>{{ $x->trabajador->cedula }}</td><td>{{ $x->trabajador->cargo }}</td>
            <td>{{ $x->fecha->format('d/m/Y') }}</td><td style="white-space:nowrap">{{ $x->hora_inicio }} a {{ $x->hora_fin }}</td><td>{{ $x->actividad }}</td>
            <td style="text-align:right">{{ Recargos::horas($x->horas) }}</td><td>{{ $x->reparto() }}</td><td>{{ $x->aprobador?->name }}</td></tr>
    @empty
        <tr><td colspan="10">No hay horas extra aprobadas en este período.</td></tr>
    @endforelse
    </tbody>
</table>

<h2>Permisos laborales ({{ $datos['permisos']->count() }})</h2>
<table class="datos">
    <thead><tr><th>No.</th><th>Nombre</th><th>C.C.</th><th>Fecha</th><th style="text-align:right">Tiempo</th><th>Motivo</th><th>Remunerado</th><th>Cruza con horas extra</th><th>Estado</th></tr></thead>
    <tbody>
    @forelse($datos['permisos'] as $p)
        <tr><td>{{ $p['registro']->id }}</td><td>{{ $p['trabajador']?->nombre }}</td><td>{{ $p['trabajador']?->cedula }}</td><td>{{ $p['fecha'] }}</td>
            <td style="text-align:right">{{ $p['modalidad'] === 'Horas' ? Recargos::horas($p['horas']).' h' : $p['dias'].' d' }}</td><td>{{ $p['motivo'] }}</td>
            <td>{{ $p['remunerado'] ?? 'Sin definir' }}</td><td>{{ $p['cruza_extras'] }}</td><td @if(! $p['aprobado']) style="color:#b45309" @endif>{{ $p['estado'] }}</td></tr>
    @empty
        <tr><td colspan="9">No hay permisos en este período.</td></tr>
    @endforelse
    </tbody>
</table>

<h2>Incapacidades ({{ $datos['incapacidades']->count() }})</h2>
<table class="datos">
    <thead><tr><th>Nombre</th><th>C.C.</th><th>Origen</th><th>Desde</th><th>Hasta</th><th style="text-align:right">Días totales</th><th style="text-align:right">Días en el período</th></tr></thead>
    <tbody>
    @forelse($datos['incapacidades'] as $x)
        <tr><td>{{ $x['trabajador']?->nombre }}</td><td>{{ $x['trabajador']?->cedula }}</td><td>{{ Incapacidad::ORIGENES[$x['incapacidad']->origen] ?? $x['incapacidad']->origen }}{{ $x['incapacidad']->prorroga ? ' (prórroga)' : '' }}</td>
            <td>{{ $x['incapacidad']->desde->format('d/m/Y') }}</td><td>{{ $x['incapacidad']->hasta->format('d/m/Y') }}</td><td style="text-align:right">{{ $x['incapacidad']->dias }}</td><td style="text-align:right">{{ $x['dias'] }}</td></tr>
    @empty
        <tr><td colspan="7">No hay incapacidades en este período.</td></tr>
    @endforelse
    </tbody>
</table>

<table style="margin-top:22px;width:100%">
    <tr>
        @foreach(['Elaborado por' => $elaboro->name, 'Aprobado por' => $datos['aprobadores']->pluck('name')->implode(', '), 'Recibido por gestión humana' => ''] as $l => $n)
            <td style="width:33%;padding:0 10px;vertical-align:bottom"><div style="border-top:1px solid #111;padding-top:3px"><b>{{ $l }}:</b> {{ $n }}<br>Cargo:<br>Fecha:</div></td>
        @endforeach
    </tr>
</table>
<p class="nota">Recargos sobre el valor de la hora ordinaria{{ $datos['cambia_recargo'] ? ' (el recargo dominical cambia dentro del período; se muestran los del último día)' : '' }}: extra diurna {{ $pct['diurnas'] }} %, extra nocturna {{ $pct['nocturnas'] }} %,
    extra dominical o festiva diurna {{ $pct['diurnas_festivo'] }} % y nocturna {{ $pct['nocturnas_festivo'] }} %. Jornada nocturna desde las {{ Recargos::inicioNocturna($hasta) - 12 }}:00 p. m. (CST y Ley 2466 de 2025).
    En el resumen solo suman las horas extra y los permisos aprobados; un permiso sin remuneración definida se toma como remunerado.</p>
@endsection
