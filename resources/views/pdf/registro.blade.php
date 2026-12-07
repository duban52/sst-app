@extends('pdf.base', ['empresa' => $r->empresa, 'titulo' => $r->titulo(), 'codigo' => $r->definicion['codigo'] ?? null, 'version' => $r->plantilla_version, 'consecutivo' => 'Registro No. '.$r->id])
@section('contenido')
<table style="margin:6px 0">
    <tr>
        <td><b>Diligenciado:</b> {{ ($r->diligenciado_at ?? $r->created_at)->format('d/m/Y g:i a') }} por {{ $r->user->name }}</td>
        <td><b>Estado:</b> {{ \App\Models\Registro::ESTADOS[$r->estado] }} @if($r->resultado) · <b>{{ $r->resultado === 'no_apto' ? 'NO APTO' : 'APTO' }}</b>@endif</td>
    </tr>
    @if($r->vehiculo)
        <tr><td><b>Vehículo:</b> {{ $r->vehiculo->placa }} · {{ \App\Models\Vehiculo::TIPOS[$r->vehiculo->tipo] }} {{ $r->vehiculo->marca }} · {{ number_format((int) $r->valor('kilometraje'), 0, ',', '.') }} km</td>
            <td><b>SOAT:</b> {{ $r->vehiculo->soat_vence?->format('d/m/Y') ?? '—' }} · <b>Técnico-mecánica:</b> {{ $r->vehiculo->tecnomecanica_vence?->format('d/m/Y') ?? '—' }}</td></tr>
    @endif
</table>
@if($r->alertas)
    <h3>Novedades</h3>
    @foreach($r->alertas as $a)<div class="{{ $a['critico'] ? 'text-red-700 font-semibold' : '' }}">{{ $a['label'] }}: {{ $a['valor'] }} @if($a['obs'])— {{ $a['obs'] }}@endif</div>@endforeach
@endif

@include('partials.respuestas', ['r' => $r, 'nombres' => $nombres])

<h3>Firmas</h3>
@foreach($r->firmas as $f)
    <div class="firma">
        @if($f->firmado_at && $f->imagen_path && \Illuminate\Support\Facades\Storage::exists($f->imagen_path))
            <img src="data:image/png;base64,{{ base64_encode(\Illuminate\Support\Facades\Storage::get($f->imagen_path)) }}">
        @else
            <div style="height:40px;color:#9ca3af">Sin firma</div>
        @endif
        <div style="border-top:1px solid #111827;padding-top:2px"><b>{{ $f->nombre }}</b> · CC {{ $f->cedula }}<br>{{ $f->rol }}@if($f->firmado_at)<br>{{ $f->firmado_at->format('d/m/Y g:i a') }}@endif</div>
    </div>
@endforeach

@if($r->aprobador)
    <p><b>{{ $r->estado === 'rechazado' ? 'Rechazado' : 'Aprobado' }} por:</b> {{ $r->aprobador->name }} el {{ $r->aprobado_at->format('d/m/Y g:i a') }}@if($r->cerrado_at) · <b>Cerrado:</b> {{ $r->cerrado_at->format('d/m/Y g:i a') }}@endif</p>
@endif
<p class="nota">Documento firmado electrónicamente (Ley 527 de 1999, Decreto 2364 de 2012). Cada firma guarda fecha, hora, IP, dispositivo y la huella SHA-256 del contenido firmado. Huella: {{ $r->hashContenido() }}.
    @if($r->firmas->whereNotNull('hash')->contains(fn ($f) => $f->hash !== $r->hashContenido())) ADVERTENCIA: el contenido cambió después de alguna firma. @endif</p>
@endsection
