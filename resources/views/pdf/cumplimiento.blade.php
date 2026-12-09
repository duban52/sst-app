{{-- Cumplimiento del preoperacional a PDF: resumen, matriz diaria compacta y días sin diligenciar. --}}
@extends('pdf.base')
@section('contenido')
@php
    use App\Support\Cumplimiento;
    $t = $datos['totales'];
    $fondo = ['ok' => '#dcfce7', 'no_apto' => '#fde68a', 'falta' => '#dc2626', 'incapacidad' => '#dbeafe', 'permiso' => '#e5e7eb', 'no_laboral' => '#f3f4f6', 'sin_asignar' => '#fff', 'hoy' => '#fff', 'futuro' => '#fff'];
@endphp
<p style="margin:6px 0 2px"><b>Período:</b> {{ $periodo }} · <b>Filtros:</b> {{ $filtros }}</p>
<p style="margin:0 0 6px"><b>Cumplimiento:</b> {{ $t['pct'] === null ? '—' : number_format($t['pct'], 1, ',', '.').'%' }} ({{ $t['cumplidos'] }} de {{ $t['exigidos'] }} días exigidos) ·
    <b>Días sin preoperacional:</b> {{ $t['faltas'] }} · <b>Justificados:</b> {{ $t['justificados'] }} · <b>NO APTO:</b> {{ $t['no_aptos'] }} · <b>Conductores:</b> {{ $t['trabajadores'] }}</p>

<h2>Resumen por trabajador</h2>
<table class="datos">
    <thead><tr><th>Trabajador</th><th>Cédula</th><th>Vehículo(s)</th><th>Días exigidos</th><th>Diligenciados</th><th>No diligenciados</th><th>Justificados</th><th>No aptos</th><th>% cumplimiento</th></tr></thead>
    <tbody>
    @forelse($datos['filas'] as $f)
        <tr><td>{{ $f['trabajador']->nombre }}</td><td>{{ $f['trabajador']->cedula }}</td><td>{{ $f['placas'] }}</td><td>{{ $f['exigidos'] }}</td><td>{{ $f['cumplidos'] }}</td>
            <td @if($f['faltas']) style="color:#b91c1c;font-weight:bold" @endif>{{ $f['faltas'] }}</td><td>{{ $f['justificados'] }}</td><td>{{ $f['no_aptos'] }}</td><td>{{ $f['pct'] === null ? '—' : number_format($f['pct'], 1, ',', '.').'%' }}</td></tr>
    @empty
        <tr><td colspan="9">No hay conductores con vehículo asignado para este filtro.</td></tr>
    @endforelse
    </tbody>
</table>

@if($datos['filas']->isNotEmpty())
<h2>Matriz diaria</h2>
<table class="datos" style="font-size:6.5px">
    <thead><tr><th>Trabajador</th>@foreach($datos['dias'] as $d)<th style="text-align:center;padding:2px 1px">{{ $d->format('d') }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach($datos['filas'] as $f)
        <tr><td style="white-space:nowrap">{{ \Illuminate\Support\Str::limit($f['trabajador']->nombre, 28) }}</td>
            @foreach($f['dias'] as $e)<td style="text-align:center;padding:2px 1px;background:{{ $fondo[$e] }};{{ $e === 'falta' ? 'color:#fff;font-weight:bold' : '' }}">{{ Cumplimiento::ESTADOS[$e][0] }}</td>@endforeach</tr>
    @endforeach
    </tbody>
</table>
<p class="nota">@foreach(Cumplimiento::ESTADOS as [$s, $l])@if($s !== ''){{ $s }} = {{ $l }}. @endif @endforeach</p>
@endif

<h2>Días sin preoperacional ({{ $datos['detalle']->count() }})</h2>
<table class="datos">
    <thead><tr><th>Fecha</th><th>Día</th><th>Trabajador</th><th>Cédula</th><th>Cargo</th><th>Vehículo(s)</th></tr></thead>
    <tbody>
    @forelse($datos['detalle'] as $x)
        <tr><td>{{ $x['fecha']->format('d/m/Y') }}</td><td>{{ ucfirst($x['fecha']->locale('es')->dayName) }}</td><td>{{ $x['trabajador']->nombre }}</td><td>{{ $x['trabajador']->cedula }}</td><td>{{ $x['trabajador']->cargo }}</td><td>{{ $x['placas'] }}</td></tr>
    @empty
        <tr><td colspan="6">Nadie dejó de llenar el preoperacional en este período.</td></tr>
    @endforelse
    </tbody>
</table>
<p class="nota">Deben llenarlo los trabajadores activos registrados como conductor de un vehículo activo. Cuenta el preoperacional que hizo o firmó como conductor ese día.
    Las incapacidades y los permisos aprobados por días justifican la ausencia. Jornada: {{ $t['jornada'] }}{{ $t['festivos'] ? ', sin festivos de Colombia' : ', festivos incluidos' }}.</p>
@endsection
