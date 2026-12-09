@extends('layouts.app')
@section('titulo', $r->titulo())
@section('contenido')
@php $u = auth()->user(); @endphp
<div class="mx-auto max-w-2xl space-y-4">
    <div class="flex items-start justify-between gap-2">
        <div>
            <p class="text-xs text-gray-500">{{ $r->definicion['codigo'] ?? '' }} · No. {{ $r->id }} · versión {{ $r->plantilla_version }}</p>
            <h1 class="text-xl font-bold">{{ $r->titulo() }}</h1>
            <p class="text-sm text-gray-600">{{ ($r->diligenciado_at ?? $r->created_at)->format('d/m/Y g:i a') }} · por {{ $r->user->name }}</p>
            @if($r->origen)<p class="text-xs text-gray-600">Creado desde el <a class="text-marca-600 underline" href="{{ route('registros.show', $r->origen) }}">{{ $r->origen->titulo() }} No. {{ $r->origen->id }}</a></p>@endif
            @foreach($r->derivados as $d)<p class="text-xs text-gray-600">Con este se creó el <a class="text-marca-600 underline" href="{{ route('registros.show', $d) }}">{{ $d->titulo() }} No. {{ $d->id }}</a></p>@endforeach
            @if($r->diligenciado_at)<p class="text-xs text-amber-700">Diligenciado sin conexión; llegó al sistema el {{ $r->created_at->format('d/m/Y g:i a') }}.</p>@endif
        </div>
        <div class="flex shrink-0 gap-1">
            <a href="{{ route('registros.pdf', $r) }}" class="btn btn-sec px-3">PDF</a>
            <a href="{{ route('registros.excel', $r) }}" class="btn btn-sec px-3">Excel</a>
            <a href="{{ route('registros.imprimir', $r) }}" target="_blank" class="btn btn-sec px-3" title="Imprimir">🖨</a>
        </div>
    </div>

    <div class="flex flex-wrap gap-2">
        @include('partials.estado', ['r' => $r])
        @if($r->vehiculo)<span class="chip bg-gray-100 text-gray-800">{{ $r->vehiculo->placa }} · {{ number_format($r->valor('kilometraje'), 0, ',', '.') }} km</span>@endif
    </div>

    @if($r->alertas)
        <div class="card {{ $r->resultado === 'no_apto' ? 'bg-red-50 ring-red-200' : 'bg-amber-50 ring-amber-200' }}">
            <p class="font-semibold {{ $r->resultado === 'no_apto' ? 'text-red-800' : 'text-amber-900' }}">
                {{ $r->resultado === 'no_apto' ? 'Condiciones críticas: no se debe operar / ejecutar' : 'Novedades reportadas' }}
            </p>
            <ul class="mt-1 space-y-1 text-sm">
                @foreach($r->alertas as $a)
                    <li><span class="{{ $a['critico'] ? 'font-semibold text-red-700' : '' }}">{{ $a['label'] }}: {{ $a['valor'] }}</span> @if($a['obs'])— {{ $a['obs'] }}@endif</li>
                @endforeach
            </ul>
            @if(auth()->user()->esRol('admin_sst'))
                <a href="{{ route('matrices.create', ['acciones', 'origen' => 'inspeccion', 'origen_detalle' => $r->titulo().' No. '.$r->id, 'descripcion' => collect($r->alertas)->map(fn ($a) => "Corregir: {$a['label']} ({$a['valor']})")->implode('; ')]) }}"
                   class="mt-2 inline-block text-sm text-marca-600 underline">Crear acción correctiva con estas novedades</a>
            @endif
        </div>
    @endif

    @if($r->motivo_rechazo)
        <div class="card bg-red-50 text-sm text-red-800 ring-red-200"><b>Rechazado:</b> {{ $r->motivo_rechazo }}</div>
    @endif

    {{-- Firmas --}}
    <section class="card">
        <h2 class="mb-2 font-semibold">Firmas ({{ $r->firmas->whereNotNull('firmado_at')->count() }} de {{ $r->firmas->count() }})</h2>
        <div class="divide-y divide-gray-100">
            @foreach($r->firmas as $f)
                @php $puede = $r->puedeFirmar($f, $u); @endphp
                <div class="py-3" x-data="{ abierto: false }">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <p class="font-medium">{{ $f->nombre }}</p>
                            <p class="text-xs text-gray-500">{{ $f->rol }} · CC {{ $f->cedula }}</p>
                            @if(!$f->firmado_at && !$puede && !empty($r->definicion['firma_personal']) && !in_array($r->estado, ['rechazado', 'cerrado']))<p class="text-xs text-gray-500">Firma desde su propio usuario.</p>@endif
                        </div>
                        @if($f->firmado_at)
                            <div class="text-right">
                                <img src="{{ route('firmas.imagen', $f) }}" alt="Firma de {{ $f->nombre }}" class="ml-auto h-12">
                                <p class="text-xs text-gray-500">{{ $f->firmado_at->format('d/m/Y g:i a') }}</p>
                                @if($f->trasladada_de)<p class="text-xs text-gray-500">Trasladada del {{ $r->origen?->titulo() }} No. {{ $r->origen_id }}</p>@endif
                            </div>
                        @elseif($puede)
                            <button type="button" class="btn btn-primario" @click="abierto = !abierto">{{ $f->rol === 'Asistente' ? 'Confirmar asistencia' : 'Firmar' }}</button>
                        @else
                            <span class="chip bg-amber-100 text-amber-800">Pendiente</span>
                        @endif
                    </div>
                    @if($puede)
                        <form x-show="abierto" x-cloak method="POST" action="{{ route('registros.firmar', [$r, $f]) }}" class="mt-3 space-y-2"
                              x-data="{ registrada: false }">
                            @csrf
                            <div x-data="gps"><input type="hidden" name="lat" data-lat><input type="hidden" name="lng" data-lng></div>
                            <p class="text-xs text-gray-600">Al firmar, {{ $f->nombre }} declara que conoce y acepta las condiciones de este documento.</p>
                            @if($f->trabajador?->user_id === $u->id && $f->trabajador?->firma_path)
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="usar_registrada" value="1" x-model="registrada" class="h-5 w-5 rounded"> Usar mi firma registrada</label>
                            @endif
                            <div x-show="!registrada" x-data="firma">@include('partials.pad')</div>
                            <button class="btn btn-ok w-full">Confirmar firma</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </section>

    {{-- Acciones --}}
    <div class="flex flex-wrap gap-2">
        @if($r->estado === 'pendiente' && $r->puedeDecidir($u))
            <form method="POST" action="{{ route('registros.aprobar', $r) }}" class="flex-1">@csrf
                <button class="btn btn-ok w-full" @disabled($r->resultado === 'no_apto')>Aprobar</button>
            </form>
        @endif
        @if($r->estado === 'aprobado' && $r->flujo() === 'aprobacion' && $u->esRol('operativo', 'supervisor', 'admin_sst', 'gerencia'))
            <form method="POST" action="{{ route('registros.cerrar', $r) }}" class="flex-1">@csrf
                <button class="btn btn-primario w-full">Cerrar trabajo (terminado)</button>
            </form>
        @endif
        @if($r->estado !== 'rechazado' && $r->derivados->isEmpty() && $u->esRol('operativo', 'supervisor', 'admin_sst', 'gerencia'))
            @if($r->clave === 'ats' && in_array('Trabajo en alturas', (array) $r->valor('permisos')))
                <a href="{{ route('registros.create', ['clave' => 'alturas', 'desde' => $r->id]) }}" class="btn btn-sec flex-1">Crear permiso de alturas con estos datos</a>
            @elseif($r->clave === 'alturas' && !$r->origen_id)
                <a href="{{ route('registros.create', ['clave' => 'ats', 'desde' => $r->id]) }}" class="btn btn-sec flex-1">Crear el ATS con estos datos</a>
            @endif
        @endif
    </div>
    @if(in_array($r->estado, ['borrador', 'pendiente', 'enviado']) && $r->puedeDecidir($u))
        <details class="card">
            <summary class="cursor-pointer text-sm font-medium text-red-700">Rechazar</summary>
            <form method="POST" action="{{ route('registros.rechazar', $r) }}" class="mt-2 space-y-2">@csrf
                <textarea name="motivo_rechazo" required rows="2" class="campo" placeholder="Motivo del rechazo"></textarea>
                <button class="btn btn-peligro w-full">Rechazar registro</button>
            </form>
        </details>
    @endif

    <div class="card">@include('partials.respuestas', ['r' => $r, 'nombres' => $nombres])</div>

    @if($r->aprobador)
        <p class="text-xs text-gray-500">{{ $r->estado === 'rechazado' ? 'Rechazado' : 'Aprobado' }} por {{ $r->aprobador->name }} el {{ $r->aprobado_at->format('d/m/Y g:i a') }}.
            @if($r->cerrado_at) Cerrado el {{ $r->cerrado_at->format('d/m/Y g:i a') }}. @endif</p>
    @endif
</div>
@endsection
