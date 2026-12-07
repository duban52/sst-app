@extends('layouts.app')
@section('titulo', 'Evaluaciones médicas')
@section('contenido')
@php $chips = ['apto' => 'bg-green-100 text-green-800', 'apto_restricciones' => 'bg-amber-100 text-amber-800', 'aplazado' => 'bg-gray-100 text-gray-700', 'no_apto' => 'bg-red-100 text-red-800']; @endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold">Evaluaciones médicas ocupacionales</h1>
        <a href="{{ route('examenes.create') }}" class="btn btn-primario">+ Evaluación</a>
    </div>
    <p class="text-xs text-gray-500">Res. 1843 de 2025. Se registra el certificado de aptitud, no la historia clínica. Restricciones y recomendaciones se guardan cifradas y solo las ven SST y gestión humana.</p>
    @include('partials.exportar', ['excel' => route('examenes.exportar', 'excel'), 'pdf' => route('examenes.exportar', 'pdf')])

    <section class="card divide-y divide-gray-100 p-0">
        <h2 class="px-4 pt-3 font-semibold">Estado por trabajador</h2>
        @foreach($trabajadores as $t)
            @php $u = $ultimos[$t->id] ?? null; $vence = $t->examen_medico_vence; @endphp
            <div class="flex items-start justify-between gap-3 px-4 py-3 text-sm">
                <div class="min-w-0">
                    <p class="font-medium">{{ $t->nombre }}</p>
                    <p class="text-xs text-gray-500">{{ $u ? \App\Models\Examen::TIPOS[$u->tipo].' del '.$u->fecha->format('d/m/Y') : 'Sin evaluaciones registradas' }}
                        @if($vence) · próxima {{ $vence->format('d/m/Y') }}@endif</p>
                    @if($u?->restricciones)<p class="text-xs text-amber-800">Restricciones: {{ $u->restricciones }}</p>@endif
                </div>
                <div class="flex shrink-0 flex-col items-end gap-1">
                    @if($u)<a href="{{ route('examenes.edit', $u) }}" class="chip {{ $chips[$u->concepto] }}">{{ \App\Models\Examen::CONCEPTOS[$u->concepto] }}</a>@endif
                    @if(!$vence || $vence->isPast())<a href="{{ route('examenes.create', ['trabajador' => $t->id]) }}" class="text-xs text-red-700 underline">{{ $vence ? 'Vencida' : 'Registrar' }}</a>@endif
                </div>
            </div>
        @endforeach
    </section>
</div>
@endsection
