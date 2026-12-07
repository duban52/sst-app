@extends('layouts.app')
@section('titulo', 'Ausentismo')
@section('contenido')
@php $origenes = \App\Models\Incapacidad::ORIGENES; @endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold">Ausentismo</h1>
        <div class="flex gap-2">
            <form><input type="month" name="mes" value="{{ $mes->format('Y-m') }}" class="campo" onchange="this.form.submit()" aria-label="Mes"></form>
            @if($puedeEditar)<a href="{{ route('ausentismo.create') }}" class="btn btn-primario">+ Incapacidad</a>@endif
        </div>
    </div>

    <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
        <div class="card"><p class="text-xs text-gray-500">Ausentismo por causa médica</p><p class="text-2xl font-bold">{{ number_format($indicador, 2, ',', '.') }}%</p>
            <p class="text-xs text-gray-500">{{ $diasMedicos }} días / {{ number_format($programados, 0, ',', '.') }} programados</p></div>
        <div class="card"><p class="text-xs text-gray-500">Días por accidente de trabajo</p><p class="text-2xl font-bold">{{ $diasPorOrigen['accidente_trabajo'] ?? 0 }}</p></div>
        <div class="card"><p class="text-xs text-gray-500">Días por enfermedad laboral</p><p class="text-2xl font-bold">{{ $diasPorOrigen['enfermedad_laboral'] ?? 0 }}</p></div>
        <div class="card"><p class="text-xs text-gray-500">Permisos aprobados</p><p class="text-2xl font-bold">{{ $permisos->count() }}</p>
            <p class="text-xs text-gray-500">{{ $permisos->sum(fn ($r) => $r->valor('total_dias')) }} días · {{ number_format($permisos->sum(fn ($r) => $r->valor('total_horas')), 1, ',', '.') }} horas</p></div>
    </div>
    <p class="text-xs text-gray-500">Indicador de la Res. 0312 de 2019 (art. 30): días de ausencia por incapacidad laboral y común / días de trabajo programados × 100. Días programados: trabajadores activos × días de lunes a sábado del mes.</p>
    @include('partials.exportar', ['excel' => route('exportar.ausentismo', ['excel', 'mes' => $mes->format('Y-m')]), 'pdf' => route('exportar.ausentismo', ['pdf', 'mes' => $mes->format('Y-m')])])

    <section class="card">
        <h2 class="mb-2 font-semibold">Incapacidades de {{ $mes->translatedFormat('F Y') }}</h2>
        @forelse($incapacidades as $i)
            <div class="flex items-center justify-between gap-2 border-t border-gray-100 py-2 text-sm">
                <div>
                    <p class="font-medium">{{ $i->trabajador->nombre }} @if($i->prorroga)<span class="chip bg-gray-100 text-gray-700">prórroga</span>@endif</p>
                    <p class="text-xs text-gray-500">{{ $origenes[$i->origen] }} · {{ $i->desde->format('d/m/Y') }} a {{ $i->hasta->format('d/m/Y') }} · {{ $i->dias }} días ({{ $i->diasEntre($mes, $mes->copy()->endOfMonth()) }} en el mes)</p>
                </div>
                @if($puedeEditar)
                    <div class="flex shrink-0 gap-3">
                        @if($i->soporte_path)<a class="text-marca-600 underline" href="{{ route('ausentismo.soporte', $i) }}">Soporte</a>@endif
                        <a class="text-marca-600 underline" href="{{ route('ausentismo.edit', $i) }}">Editar</a>
                    </div>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500">No hay incapacidades en este mes.</p>
        @endforelse
    </section>

    <section class="card">
        <div class="mb-2 flex items-center justify-between"><h2 class="font-semibold">Permisos laborales aprobados</h2><a href="{{ route('registros.index', 'permisos') }}" class="text-sm text-marca-600 underline">Ver solicitudes</a></div>
        @forelse($permisos as $r)
            <a href="{{ route('registros.show', $r) }}" class="flex justify-between border-t border-gray-100 py-2 text-sm">
                <span>{{ $nombres[$r->valor('empleado')] ?? '—' }} · {{ $r->valor('motivo') }}</span>
                <span class="text-gray-500">{{ $r->valor('total_dias') ? $r->valor('total_dias').' días' : $r->valor('total_horas').' h' }} · {{ $r->valor('remunerado') === 'No' ? 'no remunerado' : 'remunerado' }}</span>
            </a>
        @empty
            <p class="text-sm text-gray-500">No hay permisos aprobados en este mes.</p>
        @endforelse
    </section>
</div>
@endsection
