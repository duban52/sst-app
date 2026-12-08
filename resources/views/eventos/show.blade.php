@extends('layouts.app')
@section('titulo', 'Evento')
@section('contenido')
@php $abierto = $e->estado !== 'cerrado'; @endphp
<div class="mx-auto max-w-2xl space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <p class="text-sm text-gray-500">Reporte No. {{ $e->id }} · {{ \App\Models\Evento::ESTADOS[$e->estado] }}</p>
            <h1 class="text-xl font-bold">{{ \App\Models\Evento::TIPOS[$e->tipo] }}</h1>
            <p class="text-sm">{{ $e->ocurrido_at->format('d/m/Y g:i a') }} · {{ $e->lugar }}@if($e->trabajador) · {{ $e->trabajador->nombre }}@endif</p>
        </div>
        @include('partials.exportar', ['excel' => route('eventos.informe', [$e, 'excel']), 'pdf' => route('eventos.informe', [$e, 'pdf'])])
    </div>

    <section class="card space-y-1 text-sm">
        <p>{{ $e->descripcion }}</p>
        @if($e->lesion || $e->parte_cuerpo)<p class="text-gray-600">Lesión: {{ collect([$e->lesion, $e->parte_cuerpo])->filter()->implode(" · ") }}</p>@endif
        @if($e->testigos)<p class="text-gray-600">Testigos: {{ $e->testigos }}</p>@endif
        @if($e->vial)<p class="text-gray-600"><span class="chip bg-amber-100 text-amber-800">Siniestro vial</span> {{ collect([$e->vehiculo?->placa, \App\Support\Pesv::AMBITOS[$e->ambito] ?? null, \App\Support\Pesv::PERDIDAS[$e->perdida] ?? null])->filter()->implode(' · ') }}
            @if($e->costo_directo || $e->costo_indirecto) · costos ${{ number_format($e->costo_directo + $e->costo_indirecto, 0, ',', '.') }}@endif</p>@endif
        <p class="text-xs text-gray-500">Reportó {{ $e->reportante->name }} el {{ $e->created_at->format('d/m/Y g:i a') }}</p>
    </section>

    @if($e->esAccidente())
        <section class="card space-y-2">
            <h2 class="font-semibold">1. Reporte a la ARL (FURAT)</h2>
            @if($e->furat_at)
                <p class="text-sm">Radicado {{ $e->furat_radicado }} el {{ $e->furat_at->format('d/m/Y') }}
                    @if($e->furat_at->gt($e->furatLimite()))<span class="chip bg-red-100 text-red-800">fuera de plazo</span>@endif
                    @if($e->soporte_path)· <a class="text-marca-600 underline" href="{{ route('eventos.soporte', $e) }}">soporte</a>@endif</p>
            @else
                <p class="text-sm {{ $e->furatLimite()->isPast() ? 'text-red-700' : 'text-amber-700' }}">Plazo: {{ $e->furatLimite()->format('d/m/Y') }} (2 días hábiles).</p>
            @endif
            @if($gestiona && $abierto && !$e->furat_at)
                <form method="POST" enctype="multipart/form-data" action="{{ route('eventos.furat', $e) }}" class="space-y-2">
                    @csrf @method('PUT')
                    <div class="grid grid-cols-2 gap-2">
                        @include('partials.input', ['n' => 'furat_radicado', 'l' => 'No. de radicado', 'v' => null, 'req' => true])
                        @include('partials.input', ['n' => 'furat_at', 'l' => 'Fecha', 'v' => today(), 't' => 'date', 'req' => true])
                    </div>
                    <input type="file" name="soporte" accept="application/pdf,image/*" class="campo" aria-label="Soporte del FURAT">
                    <button class="btn btn-primario">Registrar FURAT</button>
                </form>
            @endif
        </section>
    @endif

    @if($e->tipo !== 'condicion')
        <section class="card space-y-2">
            <h2 class="font-semibold">{{ $e->esAccidente() ? '2.' : '1.' }} Investigación</h2>
            @if($e->investigado_at)
                <dl class="space-y-1 text-sm">
                    <div><dt class="inline font-medium">Equipo:</dt> <dd class="inline">{{ $equipo->implode(', ') }}</dd></div>
                    @if($e->agente || $e->mecanismo)<div><dt class="inline font-medium">Agente y mecanismo:</dt> <dd class="inline">{{ $e->agente }} · {{ $e->mecanismo }}</dd></div>@endif
                    <div><dt class="font-medium">Causas inmediatas</dt><dd>{{ $e->causas_inmediatas }}</dd></div>
                    <div><dt class="font-medium">Causas básicas</dt><dd>{{ $e->causas_basicas }}</dd></div>
                    <div><dt class="font-medium">Conclusiones</dt><dd>{{ $e->conclusiones }}</dd></div>
                    <div class="text-gray-600">Días de incapacidad: {{ $e->dias_incapacidad }} · días cargados: {{ $e->dias_cargados }} · investigado el {{ $e->investigado_at->format('d/m/Y') }}</div>
                </dl>
            @else
                <p class="text-sm {{ $e->investigacionLimite()->isPast() ? 'text-red-700' : 'text-amber-700' }}">Plazo: {{ $e->investigacionLimite()->format('d/m/Y') }} (15 días, Res. 1401).</p>
            @endif
            @if($gestiona && $abierto)
                <details @if(!$e->investigado_at || $errors->any()) open @endif>
                    <summary class="cursor-pointer text-sm text-marca-600">{{ $e->investigado_at ? 'Corregir la investigación' : 'Registrar la investigación' }}</summary>
                    <form method="POST" action="{{ route('eventos.investigar', $e) }}" class="mt-2 space-y-2">
                        @csrf @method('PUT')
                        <div>
                            <label class="etiqueta" for="equipo">Equipo investigador (jefe inmediato, COPASST o vigía, responsable SST)</label>
                            <select id="equipo" name="equipo[]" multiple size="5" class="campo" required>
                                @foreach($trabajadores as $id => $n)<option value="{{ $id }}" @selected(in_array($id, old('equipo', $e->equipo ?? [])))>{{ $n }}</option>@endforeach
                            </select>
                            @error('equipo')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            @include('partials.input', ['n' => 'agente', 'l' => 'Agente', 'v' => $e->agente])
                            @include('partials.input', ['n' => 'mecanismo', 'l' => 'Mecanismo', 'v' => $e->mecanismo])
                        </div>
                        @foreach(['causas_inmediatas' => 'Causas inmediatas (actos y condiciones subestándar)', 'causas_basicas' => 'Causas básicas (factores personales y del trabajo)', 'conclusiones' => 'Conclusiones y lecciones aprendidas'] as $n => $l)
                            <div><label class="etiqueta" for="{{ $n }}">{{ $l }}</label><textarea id="{{ $n }}" name="{{ $n }}" rows="3" required class="campo">{{ old($n, $e->$n) }}</textarea>
                                @error($n)<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
                        @endforeach
                        <div class="grid grid-cols-2 gap-2">
                            @include('partials.input', ['n' => 'dias_incapacidad', 'l' => 'Días de incapacidad', 'v' => $e->dias_incapacidad, 't' => 'number'])
                            @include('partials.input', ['n' => 'dias_cargados', 'l' => 'Días cargados (muerte o invalidez)', 'v' => $e->dias_cargados, 't' => 'number'])
                        </div>
                        @if($e->vial)
                            <div>
                                <label class="etiqueta" for="perdida">Nivel de pérdida del siniestro vial</label>
                                <select id="perdida" name="perdida" class="campo" required>
                                    @foreach(\App\Support\Pesv::PERDIDAS as $k => $l)<option value="{{ $k }}" @selected(old('perdida', $e->perdida) == $k)>{{ $l }}</option>@endforeach</select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                @include('partials.input', ['n' => 'costo_directo', 'l' => 'Costos directos ($)', 'v' => $e->costo_directo, 't' => 'number'])
                                @include('partials.input', ['n' => 'costo_indirecto', 'l' => 'Costos indirectos ($)', 'v' => $e->costo_indirecto, 't' => 'number'])
                            </div>
                        @endif
                        <button class="btn btn-primario">Guardar investigación</button>
                    </form>
                </details>
            @endif
        </section>
    @endif

    <section class="card space-y-2">
        <h2 class="font-semibold">Acciones</h2>
        @forelse($e->acciones as $a)
            <a @if($gestiona) href="{{ route('matrices.edit', ['acciones', $a->id]) }}" @endif class="flex justify-between gap-2 border-t border-gray-100 py-2 text-sm">
                <span>{{ $a->descripcion }} <span class="text-gray-500">· {{ $a->responsable?->nombre ?? 'sin responsable' }} · {{ $a->fecha_limite?->format('d/m/Y') }}</span></span>
                <span class="chip shrink-0 {{ $a->estado === 'cerrada' ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800' }}">{{ ucfirst($a->estado) }}</span>
            </a>
        @empty
            <p class="text-sm text-gray-500">Aún no hay acciones.</p>
        @endforelse
        @if($gestiona && $abierto)
            <form method="POST" action="{{ route('eventos.accion', $e) }}" class="space-y-2 border-t border-gray-100 pt-2">
                @csrf
                <textarea name="descripcion" rows="2" required class="campo" placeholder="Nueva acción: qué se va a hacer" aria-label="Acción"></textarea>
                <div class="grid gap-2 sm:grid-cols-3">
                    <select name="tipo" class="campo" aria-label="Tipo">@foreach(\App\Models\Accion::TIPOS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
                    <select name="responsable_id" class="campo" aria-label="Responsable"><option value="">Responsable…</option>@foreach($trabajadores as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                    <input type="date" name="fecha_limite" required class="campo" aria-label="Fecha límite" min="{{ today()->format('Y-m-d') }}">
                </div>
                <button class="btn btn-sec">Agregar acción</button>
            </form>
        @endif
    </section>

    @include('eventos.carpeta')

    @if($gestiona && $abierto)
        <form method="POST" action="{{ route('eventos.cerrar', $e) }}">@csrf<button class="btn btn-ok w-full">Cerrar el caso</button></form>
    @elseif($e->cerrado_at)
        <p class="text-center text-sm text-green-700">Caso cerrado el {{ $e->cerrado_at->format('d/m/Y') }}.</p>
    @endif
</div>
@endsection
