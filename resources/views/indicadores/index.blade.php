@extends('layouts.app')
@section('titulo', 'Indicadores')
@section('contenido')
@php
    use App\Support\Indicadores;
    $ultimo = $serie ? end($serie) : null;
    $mesUltimo = $serie ? array_key_last($serie) : null;
    $num = fn ($v) => number_format($v, 2, ',', '.');
@endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold">Indicadores del SG-SST</h1>
        <form><input type="number" name="anio" value="{{ $anio }}" min="2000" max="{{ now()->year }}" class="campo w-24" onchange="this.form.submit()" aria-label="Año"></form>
    </div>
    <p class="text-xs text-gray-500">Res. 0312 de 2019, art. 30. Se calculan solos con los accidentes, enfermedades laborales e incapacidades registrados;
        el día 1 de cada mes queda guardado el mes que cerró. Los anuales se acumulan desde enero.@if($mesUltimo) Datos a {{ Indicadores::MESES[$mesUltimo] }} {{ $anio }}{{ $anio == now()->year && $mesUltimo == now()->month ? ' (mes en curso)' : '' }}.@endif</p>

    @if(! $ultimo)
        <p class="card text-sm text-gray-500">No hay meses para mostrar en {{ $anio }}.</p>
    @else
        @include('partials.exportar', ['excel' => route('indicadores.exportar', ['excel', 'anio' => $anio]), 'pdf' => route('indicadores.exportar', ['pdf', 'anio' => $anio])])

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach(Indicadores::NOMBRES as $k => [$nombre, $lectura, $periodo])
                @php $valores = array_column($serie, $k); $max = max($valores) ?: 1; @endphp
                <section class="card">
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-sm text-gray-500">{{ $nombre }}</p>
                        <span class="chip shrink-0 bg-gray-100 text-gray-700">{{ $periodo }}</span>
                    </div>
                    <p class="text-2xl font-bold">{{ $num($ultimo[$k]) }}</p>
                    <p class="text-xs text-gray-500">{{ $lectura }}</p>
                    <div class="mt-3 flex h-12 items-end gap-0.5" role="img" aria-label="Tendencia de {{ $nombre }} por mes">
                        @foreach(range(1, 12) as $m)
                            @php $v = $serie[$m][$k] ?? null; @endphp
                            <div class="flex-1 rounded-t {{ $v === null ? 'bg-gray-100' : ($m === $mesUltimo ? 'bg-marca-600' : 'bg-marca-600/40') }}"
                                 style="height: {{ $v === null ? 4 : max(4, round(100 * $v / $max)) }}%" title="{{ Indicadores::MESES[$m] }}: {{ $v === null ? 'sin dato' : $num($v) }}"></div>
                        @endforeach
                    </div>
                    <div class="mt-1 flex justify-between text-[10px] text-gray-400"><span>Ene</span><span>Dic</span></div>
                </section>
            @endforeach
        </div>

        <section class="card overflow-x-auto p-0">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs text-gray-500">
                    <tr><th class="px-3 py-2">Mes</th><th class="px-3 py-2">Trab.</th><th class="px-3 py-2">AT</th><th class="px-3 py-2">Días perdidos</th>
                        <th class="px-3 py-2">EL nuevas</th><th class="px-3 py-2">Ausencia médica</th><th class="px-3 py-2">Días prog.</th>@if($puedeRecalcular)<th></th>@endif</tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($meses as $m => $f)
                        <tr>
                            <td class="px-3 py-2 font-medium">{{ Indicadores::MESES[$m] }}</td><td class="px-3 py-2">{{ $f->trabajadores }}</td>
                            <td class="px-3 py-2">{{ $f->accidentes }}@if($f->mortales) ({{ $f->mortales }} mortal)@endif</td><td class="px-3 py-2">{{ $f->dias_perdidos }}</td>
                            <td class="px-3 py-2">{{ $f->el_nuevos }}</td><td class="px-3 py-2">{{ $f->dias_ausencia }}</td><td class="px-3 py-2">{{ $f->dias_programados }}</td>
                            @if($puedeRecalcular)
                                <td class="px-3 py-2 text-right">
                                    @if($f->exists)
                                        <form method="POST" action="{{ route('indicadores.recalcular') }}">@csrf
                                            <input type="hidden" name="anio" value="{{ $anio }}"><input type="hidden" name="mes" value="{{ $m }}">
                                            <button class="text-xs text-marca-600 hover:underline" title="Vuelve a tomar los datos registrados de ese mes">Recalcular</button>
                                        </form>
                                    @else
                                        <span class="text-xs text-gray-400">en curso</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
</div>
@endsection
