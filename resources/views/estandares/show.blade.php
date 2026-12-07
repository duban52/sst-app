@extends('layouts.app')
@section('titulo', 'Autoevaluación '.$a->anio)
@section('contenido')
@php
    [$val, $color, $accion] = $a->valoracion();
    $k = fn ($c) => str_replace('.', '_', $c);
    $inicial = collect($tabla)->mapWithKeys(fn ($i, $c) => [$k($c) => old('c.'.$k($c), $items[$c]->calificacion)]);
    $valores = collect($tabla)->mapWithKeys(fn ($i, $c) => [$k($c) => $i[3]]);
    $colores = ['red' => 'bg-red-100 text-red-800', 'amber' => 'bg-amber-100 text-amber-800', 'green' => 'bg-green-100 text-green-800'];
@endphp
<div class="space-y-4" x-data="{ c: @js($inicial), v: @js($valores),
    get total() { return Object.values(this.v).reduce((s, x) => s + x, 0) },
    get puntaje() { return Object.keys(this.v).reduce((s, k) => s + (['cumple', 'no_aplica'].includes(this.c[k]) ? this.v[k] : 0), 0) * 100 / this.total },
    get faltan() { return Object.keys(this.v).filter(k => !this.c[k]).length } }">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h1 class="text-xl font-bold">Autoevaluación {{ $a->anio }}</h1>
            <p class="text-sm text-gray-500">{{ $a->estandares }} estándares · {{ $a->trabajadores }} trabajadores · riesgo {{ $a->clase_riesgo }} · {{ $a->estado === 'cerrada' ? 'cerrada el '.$a->cerrada_at->format('d/m/Y') : 'en curso' }}</p>
        </div>
        @include('partials.exportar', ['excel' => route('estandares.exportar', [$a, 'excel']), 'pdf' => route('estandares.exportar', [$a, 'pdf'])])
    </div>

    <div class="card sticky top-16 z-10 flex items-center justify-between gap-3">
        <div>
            <p class="text-xs text-gray-500">Puntaje</p>
            <p class="text-3xl font-bold" x-text="puntaje.toFixed(1).replace('.', ',') + '%'">{{ number_format($a->puntaje, 1, ',', '.') }}%</p>
            <p class="text-xs text-gray-500" x-show="faltan" x-text="faltan + ' ítems sin calificar'"></p>
        </div>
        <span class="chip text-sm" :class="puntaje < 60 ? 'bg-red-100 text-red-800' : (puntaje <= 85 ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800')"
              x-text="puntaje < 60 ? 'Crítico' : (puntaje <= 85 ? 'Moderadamente aceptable' : 'Aceptable')">{{ $val }}</span>
    </div>
    @if($a->estado === 'cerrada')<p class="text-sm"><strong>{{ $val }}:</strong> {{ $accion }}</p>@endif

    <form method="POST" enctype="multipart/form-data" action="{{ route('estandares.update', $a) }}" class="space-y-3">
        @csrf @method('PUT')
        @foreach(collect($tabla)->groupBy(fn ($i) => $i[0], true) as $ciclo => $grupo)
            <h2 class="pt-2 text-lg font-bold">{{ \App\Support\Estandares0312::CICLOS[$ciclo] }}</h2>
            @foreach($grupo as $codigo => [, $estandar, $nombre, $valor])
                @php $it = $items[$codigo]; $kk = $k($codigo); @endphp
                <div class="card space-y-2" id="i{{ $kk }}">
                    <p class="text-sm"><span class="font-semibold">{{ $codigo }}</span> {{ $nombre }} <span class="text-xs text-gray-500">· {{ $estandar }} · vale {{ str_replace('.', ',', $valor) }}</span></p>
                    @if($edita)
                        <div class="grid grid-cols-3 gap-2">
                            @foreach(\App\Models\Autoevaluacion::CALIFICACIONES as $ck => $cl)
                                <label class="flex min-h-11 cursor-pointer items-center justify-center rounded-lg text-sm ring-1 ring-gray-300"
                                       :class="c['{{ $kk }}'] === '{{ $ck }}' && '{{ $ck === 'no_cumple' ? 'bg-red-600 text-white ring-red-600' : 'bg-marca-600 text-white ring-marca-600' }}'">
                                    <input type="radio" name="c[{{ $kk }}]" value="{{ $ck }}" x-model="c['{{ $kk }}']" class="sr-only"> {{ $cl }}
                                </label>
                            @endforeach
                        </div>
                        <details @if($it->justificacion || $it->evidencia || $errors->has("j.$kk")) open @endif class="text-sm">
                            <summary class="cursor-pointer text-marca-600">Justificación y evidencia</summary>
                            <div class="mt-2 space-y-2">
                                <textarea name="j[{{ $kk }}]" rows="2" class="campo" placeholder="Justificación (obligatoria si no aplica) o hallazgo">{{ old("j.$kk", $it->justificacion) }}</textarea>
                                @error("j.$kk")<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                                <textarea name="e[{{ $kk }}]" rows="2" class="campo" placeholder="Evidencia: qué documento o registro lo demuestra">{{ old("e.$kk", $it->evidencia) }}</textarea>
                                <input type="file" name="f[{{ $kk }}]" class="campo" accept=".pdf,.doc,.docx,.xls,.xlsx,image/*" aria-label="Archivo de evidencia">
                                @if($it->archivo_path)<a href="{{ route('estandares.archivo', [$a, $it]) }}" class="text-marca-600 underline">Ver archivo cargado</a>@endif
                            </div>
                        </details>
                    @else
                        <p class="text-sm"><span class="chip {{ ['cumple' => 'bg-green-100 text-green-800', 'no_cumple' => 'bg-red-100 text-red-800', 'no_aplica' => 'bg-gray-100 text-gray-700'][$it->calificacion] ?? 'bg-gray-100 text-gray-700' }}">{{ \App\Models\Autoevaluacion::CALIFICACIONES[$it->calificacion] ?? 'Sin calificar' }}</span>
                            {{ $it->justificacion }} @if($it->evidencia)<span class="text-gray-500">· Evidencia: {{ $it->evidencia }}</span>@endif
                            @if($it->archivo_path)<a href="{{ route('estandares.archivo', [$a, $it]) }}" class="text-marca-600 underline">archivo</a>@endif</p>
                    @endif
                </div>
            @endforeach
        @endforeach
        @if($edita)<div class="sticky bottom-20 z-10"><button class="btn btn-primario w-full shadow-lg">Guardar avance</button></div>@endif
    </form>

    @if($edita)
        <form method="POST" action="{{ route('estandares.cerrar', $a) }}" onsubmit="return confirm('Al cerrar ya no se puede editar y se crea el plan de mejoramiento con los ítems que no cumplen. ¿Guardaste el avance?')" class="card space-y-2">
            @csrf
            <p class="text-sm">Cuando todos los ítems estén calificados y guardados, cierra la autoevaluación. Cada ítem que no cumple se vuelve una acción del plan de mejoramiento.</p>
            <button class="btn btn-ok w-full">Cerrar autoevaluación</button>
        </form>
    @endif

    @if($acciones->isNotEmpty())
        <section class="card">
            <div class="mb-2 flex items-center justify-between"><h2 class="font-semibold">Plan de mejoramiento</h2><a href="{{ route('matrices.index', 'acciones') }}" class="text-sm text-marca-600 underline">Gestionar acciones</a></div>
            @foreach($acciones as $x)
                <p class="border-t border-gray-100 py-2 text-sm">{{ $x->descripcion }} <span class="text-gray-500">· {{ $x->responsable?->nombre ?? 'sin responsable' }} · {{ $x->fecha_limite?->format('d/m/Y') }} · {{ $x->estado }}</span></p>
            @endforeach
        </section>
    @endif
</div>
@endsection
