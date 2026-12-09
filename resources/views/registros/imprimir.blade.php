<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $r->definicion['codigo'] ?? '' }} No. {{ $r->id }} · {{ $r->titulo() }}</title>
    @vite(['resources/css/app.css'])
    <style>@page { size: letter; margin: 12mm; } body { font-size: 12px; }</style>
    @include('partials.marca', ['empresa' => $r->empresa])
</head>
<body class="bg-white p-4 text-gray-900">
<div class="no-print mb-4 flex gap-2">
    <button onclick="window.print()" class="btn btn-primario">Imprimir / Guardar PDF</button>
    <a href="{{ route('registros.show', $r) }}" class="btn btn-sec">Volver</a>
</div>

<table class="mb-3 w-full border border-gray-800 text-center text-xs">
    <tr>
        <td rowspan="3" class="w-1/4 border border-gray-800 p-2 font-bold">
            @if($r->empresa->logo_path)<img src="{{ route('marca.logo', [$r->empresa, 'v' => $r->empresa->updated_at?->timestamp]) }}" alt="" style="max-height:3rem;max-width:10rem;object-fit:contain;margin:0 auto 2px">@endif
            {{ $r->empresa->nombre }}<br><span class="font-normal">NIT {{ $r->empresa->nit }}</span></td>
        <td class="border border-gray-800 p-1 font-semibold">{{ $r->empresa->ajuste('encabezado') }}</td>
        <td class="w-1/4 border border-gray-800 p-1">Código: {{ $r->definicion['codigo'] ?? '' }}</td>
    </tr>
    <tr>
        <td rowspan="2" class="border border-gray-800 p-1 text-sm font-bold uppercase">{{ $r->titulo() }}</td>
        <td class="border border-gray-800 p-1">Versión: {{ $r->plantilla_version }}</td>
    </tr>
    <tr><td class="border border-gray-800 p-1">Registro No. {{ $r->id }}</td></tr>
</table>

<table class="mb-3 w-full text-xs">
    <tr>
        <td><b>Diligenciado:</b> {{ ($r->diligenciado_at ?? $r->created_at)->format('d/m/Y g:i a') }} por {{ $r->user->name }}</td>
        <td><b>Estado:</b> {{ \App\Models\Registro::ESTADOS[$r->estado] }} @if($r->resultado) · <b>{{ $r->resultado === 'no_apto' ? 'NO APTO' : 'APTO' }}</b>@endif</td>
    </tr>
    @if($r->vehiculo)
        <tr>
            <td><b>Vehículo:</b> {{ $r->vehiculo->placa }} · {{ \App\Models\Vehiculo::TIPOS[$r->vehiculo->tipo] }} {{ $r->vehiculo->marca }} {{ $r->vehiculo->modelo }} · {{ number_format($r->valor('kilometraje'), 0, ',', '.') }} km</td>
            <td><b>SOAT:</b> {{ $r->vehiculo->soat_vence?->format('d/m/Y') ?? '—' }} · <b>Técnico-mecánica:</b> {{ $r->vehiculo->tecnomecanica_vence?->format('d/m/Y') ?? '—' }}</td>
        </tr>
    @endif
</table>

@include('partials.respuestas', ['r' => $r, 'nombres' => $nombres])

<h3 class="mb-1 mt-4 bg-gray-100 px-2 py-1 text-sm font-semibold uppercase">Firmas</h3>
<div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
    @foreach($r->firmas as $f)
        <div class="break-inside-avoid border border-gray-300 p-2 text-xs">
            @if($f->firmado_at)
                <img src="{{ route('firmas.imagen', $f) }}" alt="" class="h-14">
            @else
                <div class="flex h-14 items-center text-gray-400">Sin firma</div>
            @endif
            <div class="border-t border-gray-800 pt-1">
                <b>{{ $f->nombre }}</b> · CC {{ $f->cedula }}<br>{{ $f->rol }}
                @if($f->firmado_at)<br>{{ $f->firmado_at->format('d/m/Y g:i a') }}@endif
            </div>
        </div>
    @endforeach
</div>

@if($r->aprobador)
    <p class="mt-3 text-xs"><b>{{ $r->estado === 'rechazado' ? 'Rechazado' : 'Aprobado' }} por:</b> {{ $r->aprobador->name }} el {{ $r->aprobado_at->format('d/m/Y g:i a') }}
        @if($r->cerrado_at) · <b>Cerrado:</b> {{ $r->cerrado_at->format('d/m/Y g:i a') }}@endif</p>
@endif

@if($r->empresa->ajuste('pie'))<p class="mt-3 text-xs text-gray-500">{{ $r->empresa->ajuste('pie') }}</p>@endif
<p class="mt-4 text-[10px] text-gray-500">
    Documento firmado electrónicamente (Ley 527 de 1999, Decreto 2364 de 2012). Cada firma guarda fecha, hora, IP, dispositivo y la huella SHA-256 del contenido firmado.
    Huella actual: {{ $r->hashContenido() }}.
    @if($r->firmas->whereNotNull('hash')->contains(fn ($f) => $f->hash !== $r->hashContenido())) <b class="text-red-700">ADVERTENCIA: el contenido cambió después de alguna firma.</b> @endif
</p>
</body>
</html>
