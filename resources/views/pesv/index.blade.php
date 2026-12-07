@extends('layouts.app')
@section('titulo', 'PESV')
@section('contenido')
@php
    use App\Support\Pesv;
    $num = fn ($v, $u) => $v === null ? '—' : ($u === '$' ? '$'.number_format($v, 0, ',', '.') : number_format($v, $u === 'riesgos' ? 0 : 1, ',', '.').($u === '%' ? '%' : ''));
    $nivelTxt = $nivel ? Pesv::NIVELES[$nivel] : 'No obligada';
    $aplicables = collect(array_keys(Pesv::PASOS))->filter(fn ($n) => Pesv::aplica($n, $nivel))->count();
    $chip = ['cumple' => 'bg-green-100 text-green-800', 'no_cumple' => 'bg-red-100 text-red-800', 'no_aplica' => 'bg-gray-100 text-gray-700', 'sin_verificar' => 'bg-amber-100 text-amber-800'];
@endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold">Plan estratégico de seguridad vial</h1>
        <form><input type="number" name="anio" value="{{ $anio }}" min="2000" max="{{ now()->year }}" class="campo w-24" onchange="this.form.submit()" aria-label="Año"></form>
    </div>
    <p class="text-xs text-gray-500">Resolución 40595 de 2022 del Ministerio de Transporte. Obligatorio con más de 10 vehículos o con personal de conductores (Ley 1503 de 2011, modificada por la Ley 2050 de 2020).</p>

    <div class="grid gap-3 sm:grid-cols-4">
        <section class="card"><p class="text-sm text-gray-500">Nivel</p><p class="text-2xl font-bold">{{ $nivelTxt }}</p>
            <p class="text-xs text-gray-500">Misionalidad {{ $empresa->pesv_misionalidad }} · {{ $aplicables }} pasos aplican</p></section>
        <section class="card"><p class="text-sm text-gray-500">Flota y conductores</p><p class="text-2xl font-bold">{{ $flota }} · {{ $conductores->count() }}</p>
            <p class="text-xs text-gray-500">vehículos activos · conductores</p></section>
        <section class="card"><p class="text-sm text-gray-500">Cumplimiento de los pasos</p><p class="text-2xl font-bold">{{ $cumplimiento }}%</p>
            <p class="text-xs text-gray-500">de los que aplican en {{ $anio }}</p></section>
        <section class="card"><p class="text-sm text-gray-500">Líder del PESV</p><p class="font-bold">{{ $lider?->nombre ?? 'Sin designar' }}</p>
            <p class="text-xs text-gray-500">Comité de seguridad vial: {{ $comite }} integrantes</p></section>
    </div>

    @include('partials.exportar', ['excel' => route('pesv.exportar', ['excel', 'anio' => $anio]), 'pdf' => route('pesv.exportar', ['pdf', 'anio' => $anio])])
    <p class="text-right text-xs text-gray-500">Reporte de autogestión (literales a–l), evaluación de pasos, indicadores y diagnóstico de conductores, vehículos y contratistas.</p>

    @if($pendientes)
        <section class="card border-l-4 border-amber-500">
            <h2 class="font-semibold">Pendientes</h2>
            <ul class="mt-1 space-y-1 text-sm">
                @foreach($pendientes as [$texto, $url])
                    <li>@if($url)<a href="{{ $url }}" class="text-marca-600 underline">{{ $texto }}</a>@else{{ $texto }}@endif</li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="card" id="indicadores">
        <h2 class="font-semibold">Indicadores mínimos (paso 20)</h2>
        <p class="text-xs text-gray-500">Cortes trimestrales al 31 de marzo, 30 de junio, 30 de septiembre y 31 de diciembre. Los km salen de los preoperacionales; jornadas y velocidad, del
            <a href="{{ route('matrices.index', ['operacion_vial', 'anio' => $anio]) }}" class="text-marca-600 underline">control mensual de la operación</a>.</p>
        <div class="mt-2 divide-y divide-gray-100">
            @foreach($indicadores as $i)
                @continue($nivel && ! str_contains($i['niveles'], $nivel))
                <div class="py-2">
                    <p class="text-sm"><span class="font-medium">{{ $i['numero'] }}.</span> {{ $i['nombre'] }}</p>
                    <p class="text-xs text-gray-500">{{ $i['formula'] }}{{ $i['unidad'] === 'por millón de km' ? ' (por millón de km)' : '' }}</p>
                    <dl class="mt-1 grid grid-cols-5 gap-1 text-center text-sm">
                        @if($i['trimestres'])
                            @foreach([1, 2, 3, 4] as $q)<div class="rounded bg-gray-50 py-1"><dt class="text-[10px] text-gray-500">T{{ $q }}</dt><dd>{{ $num($i['trimestres'][$q], $i['unidad']) }}</dd></div>@endforeach
                        @else
                            <div class="col-span-4 rounded bg-gray-50 py-1 text-xs text-gray-500"><dt>Anual</dt><dd>se compara con el año anterior</dd></div>
                        @endif
                        <div class="rounded bg-marca-50 py-1 font-semibold"><dt class="text-[10px] font-normal text-gray-500">Año</dt><dd>{{ $num($i['anio'], $i['unidad']) }}</dd></div>
                    </dl>
                </div>
            @endforeach
        </div>
    </section>

    <section class="card">
        <h2 class="font-semibold">Registros del PESV</h2>
        <div class="mt-2 grid gap-2 text-sm sm:grid-cols-3">
            @foreach([['Riesgos viales', route('matrices.index', 'riesgos_viales')], ['Objetivos y metas', route('matrices.index', 'metas_pesv')], ['Plan anual del PESV', route('matrices.index', 'plan_pesv')],
                ['Infracciones de tránsito', route('matrices.index', 'comparendos')], ['Pruebas a conductores', route('matrices.index', 'pruebas_conductor')], ['Control mensual de la operación', route('matrices.index', 'operacion_vial')],
                ['Planificación de desplazamientos', route('registros.index', 'desplazamientos')], ['Inspección de vías', route('registros.index', 'vias')], ['Mantenimiento de vehículos', route('matrices.index', 'mantenimientos')],
                ['Siniestros viales', route('eventos.index')], ['Comité y líder', route('matrices.index', 'comites')], ['Vehículos', route('vehiculos.index')]] as [$l, $url])
                <a href="{{ $url }}" class="rounded-lg px-3 py-2 ring-1 ring-gray-200 hover:bg-gray-50">{{ $l }}</a>
            @endforeach
        </div>
    </section>

    @if($puedeEditar)
        <form method="POST" action="{{ route('pesv.configurar') }}" class="card grid gap-3 sm:grid-cols-3 sm:items-end">
            @csrf @method('PUT')
            <div>
                <label class="etiqueta" for="pesv_misionalidad">Misionalidad</label>
                <select id="pesv_misionalidad" name="pesv_misionalidad" class="campo">
                    <option value="2" @selected($empresa->pesv_misionalidad == 2)>2: actividad diferente al transporte</option>
                    <option value="1" @selected($empresa->pesv_misionalidad == 1)>1: servicio de transporte terrestre</option>
                </select>
            </div>
            @include('partials.input', ['n' => 'representante_legal', 'l' => 'Representante legal', 'v' => $empresa->representante_legal])
            <button class="btn btn-sec">Guardar</button>
        </form>
    @endif

    <form method="POST" action="{{ route('pesv.guardar') }}" class="space-y-3">
        @csrf <input type="hidden" name="anio" value="{{ $anio }}">
        <h2 class="font-semibold">Evaluación de los 24 pasos {{ $anio }}</h2>
        <p class="text-xs text-gray-500">Con los mismos valores de la lista de verificación de la entidad verificadora. Un paso que no aplica necesita justificación documentada.</p>
        @foreach(Pesv::PASOS as $n => [$nombre, $fase, $niveles, $requisito, $enlace])
            @php $p = $pasos[$n] ?? null; $estado = old("pasos.$n.estado", $p->estado ?? 'sin_verificar'); $aplica = Pesv::aplica($n, $nivel); @endphp
            <div class="card space-y-2 {{ $aplica ? '' : 'opacity-60' }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <p class="text-sm"><span class="font-semibold">Paso {{ $n }}.</span> {{ $nombre }}
                        <span class="text-xs text-gray-500">· {{ $fase }} · niveles {{ collect(str_split($niveles))->map(fn ($x) => Pesv::NIVELES[$x])->implode(', ') }}{{ $aplica ? '' : ' · no aplica a su nivel' }}</span></p>
                    <a href="{{ route($enlace[0], $enlace[1]) }}" class="text-xs text-marca-600 underline">Ver en la app</a>
                </div>
                <p class="text-xs text-gray-600">{{ $requisito }}</p>
                @if($puedeEditar && $aplica)
                    <div class="grid gap-2 sm:grid-cols-3">
                        <select name="pasos[{{ $n }}][estado]" class="campo" aria-label="Estado del paso {{ $n }}">
                            @foreach(Pesv::ESTADOS as $k => $l)<option value="{{ $k }}" @selected($estado === $k)>{{ $l }}</option>@endforeach
                        </select>
                        <input name="pasos[{{ $n }}][evidencia]" value="{{ old("pasos.$n.evidencia", $p->evidencia ?? '') }}" class="campo" placeholder="Evidencia" aria-label="Evidencia del paso {{ $n }}">
                        <input name="pasos[{{ $n }}][justificacion]" value="{{ old("pasos.$n.justificacion", $p->justificacion ?? '') }}" class="campo" placeholder="Justificación o hallazgo" aria-label="Justificación del paso {{ $n }}">
                    </div>
                    @error("pasos.$n.justificacion")<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                @elseif($aplica)
                    <p class="text-sm"><span class="chip {{ $chip[$estado] }}">{{ Pesv::ESTADOS[$estado] }}</span> {{ $p->evidencia ?? '' }} @if($p?->justificacion)<span class="text-gray-500">· {{ $p->justificacion }}</span>@endif</p>
                @endif
            </div>
        @endforeach
        @if($puedeEditar)<div class="sticky bottom-20 z-10"><button class="btn btn-primario w-full shadow-lg">Guardar evaluación</button></div>@endif
    </form>
</div>
@endsection
