@extends('layouts.app')
@section('titulo', $plantilla->nombre)
@section('contenido')
@php $campos = collect(\App\Support\Formato::campos($def))->groupBy('seccion'); @endphp
<form method="POST" action="{{ route('registros.store', $plantilla->clave) }}" enctype="multipart/form-data" x-data="gps" data-offline="{{ $plantilla->nombre }}" class="mx-auto max-w-2xl space-y-4">
    @csrf
    <input type="hidden" name="diligenciado_at" value="{{ old('diligenciado_at') }}">
    <input type="hidden" name="lat" data-lat><input type="hidden" name="lng" data-lng>
    @if($origen)<input type="hidden" name="desde" value="{{ $origen->id }}">@endif

    <div>
        <p class="text-xs text-gray-500">{{ $plantilla->codigo }} · versión {{ $plantilla->version }}</p>
        <h1 class="text-xl font-bold">{{ $plantilla->nombre }}</h1>
        @if($origen)
            <p class="mt-2 rounded-lg bg-marca-50 px-3 py-2 text-sm text-marca-700 ring-1 ring-marca-200">
                Trajimos los datos del {{ $origen->titulo() }} No. {{ $origen->id }}. Las secciones completas quedan cerradas (toca para revisarlas);
                solo llena lo que falta. Las firmas que ya se hicieron allí pasan a este formato al guardar.</p>
        @elseif($ultimo)
            <p class="mt-1 text-sm text-gray-600">Precargamos lo del {{ $ultimo->created_at->translatedFormat('j \d\e F') }}. Solo cambia lo que sea distinto hoy.</p>
        @endif
        @if($barajar ?? false)
            <p class="mt-1 text-sm text-gray-600">Las preguntas cambian de orden cada vez. Léelas antes de enviar.</p>
        @endif
    </div>

    @if($vehiculo)
        <input type="hidden" name="vehiculo_id" value="{{ $vehiculo->id }}">
        <div class="card space-y-3">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-2xl font-bold tracking-wider">{{ $vehiculo->placa }}</p>
                    <p class="text-sm text-gray-600">{{ \App\Models\Vehiculo::TIPOS[$vehiculo->tipo] }} · {{ $vehiculo->marca }} {{ $vehiculo->linea }} {{ $vehiculo->modelo }} @if($vehiculo->cilindraje)· {{ $vehiculo->cilindraje }} cc @endif</p>
                </div>
                <a href="{{ route('preop.elegir', ['todos' => 1]) }}" class="text-sm text-marca-600 underline">Cambiar</a>
            </div>
            <dl class="grid grid-cols-2 gap-2 text-sm">
                @foreach(\App\Models\Vehiculo::DOCUMENTOS as $campo => $label)
                    @php $f = $vehiculo->$campo; @endphp
                    <div class="rounded-lg px-3 py-2 {{ !$f ? 'bg-gray-100' : ($f->endOfDay()->isPast() ? 'bg-red-100 text-red-800' : ($f->lte(today()->addDays(30)) ? 'bg-amber-100 text-amber-800' : 'bg-green-50 text-green-800')) }}">
                        <dt class="text-xs">{{ $label }}</dt>
                        <dd class="font-semibold">{{ $f ? $f->format('d/m/Y') : 'Sin registrar' }}</dd>
                    </div>
                @endforeach
                @if($yo)
                    @php $suyas = $yo->licenciasPara($vehiculo); @endphp
                    @forelse($suyas as $l)
                        @php $f = $l['vence']; @endphp
                        <div class="rounded-lg px-3 py-2 {{ !$f ? 'bg-gray-100' : ($f->endOfDay()->isPast() ? 'bg-red-100 text-red-800' : 'bg-green-50 text-green-800') }}">
                            <dt class="text-xs">Licencia {{ $l['categoria'] }}</dt>
                            <dd class="font-semibold">{{ $f ? $f->format('d/m/Y') : 'Sin registrar' }}</dd>
                        </div>
                    @empty
                        <div class="rounded-lg px-3 py-2 {{ $yo->licenciasLista() ? 'bg-red-100 text-red-800' : 'bg-gray-100' }}">
                            <dt class="text-xs">Licencia</dt>
                            <dd class="font-semibold">{{ $yo->licenciasLista() ? 'No habilita ('.$yo->licencia_categoria.')' : 'Sin registrar' }}</dd>
                        </div>
                    @endforelse
                @endif
            </dl>
            <div>
                <label class="etiqueta" for="kilometraje">Kilometraje actual</label>
                <input id="kilometraje" name="kilometraje" type="number" inputmode="numeric" required min="{{ $vehiculo->kilometraje }}"
                       value="{{ old('kilometraje') }}" placeholder="Último: {{ number_format($vehiculo->kilometraje, 0, ',', '.') }} km" class="campo text-lg">
                @error('kilometraje')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            @if($ultimo?->alertas)
                <div class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
                    <p class="font-semibold">Novedades del último preoperacional</p>
                    <ul class="ml-4 list-disc">@foreach($ultimo->alertas as $a)<li>{{ $a['label'] }}: {{ $a['valor'] }} @if($a['obs'])— {{ $a['obs'] }}@endif</li>@endforeach</ul>
                </div>
            @endif
        </div>
    @endif

    @foreach($def['secciones'] as $i => $sec)
        @php
            // Viniendo de otro formato, la sección que ya quedó completa se muestra cerrada: solo se abre lo que falta.
            $visibles = ($campos[$i] ?? collect())->reject(fn ($c) => !empty($c['calculado']) || isset($c['si']));
            $completa = $origen && $visibles->isNotEmpty() && $visibles->every(fn ($c) => !in_array($valores[$c['id']] ?? null, [null, '', []], true));
        @endphp
        <section class="card" @if($completa) x-data="{ ver: false }" @endif>
            @if($completa)
                <button type="button" class="flex w-full items-center justify-between gap-2 text-left" @click="ver = !ver" :aria-expanded="ver">
                    <span class="font-semibold">{{ $sec['titulo'] }}</span>
                    <span class="shrink-0 text-sm text-green-700">✓ Completo · <span x-text="ver ? 'ocultar' : 'revisar'"></span></span>
                </button>
            @endif
            <div @if($completa) x-show="ver" x-cloak class="mt-2" @endif>
            <div class="flex items-center justify-between gap-2 border-b border-gray-100 pb-2">
                <h2 class="font-semibold">{{ $sec['titulo'] }}</h2>
                @if(($campos[$i] ?? collect())->where('tipo', 'check')->isNotEmpty())
                    <button type="button" class="text-sm font-medium text-green-700"
                            @click="$el.closest('section').querySelectorAll('input[data-primera]').forEach(i => i.click())">Todo {{ strtolower($sec['escala']['opciones'][0] ?? 'bien') }}</button>
                @endif
            </div>
            @if(!empty($sec['ayuda']))<p class="pt-2 text-xs text-gray-500">{{ $sec['ayuda'] }}</p>@endif
            <div class="divide-y divide-gray-100">
                @php $enPantalla = ($campos[$i] ?? collect())->reject(fn ($c) => !empty($c['calculado']))->values()->all(); @endphp
                @foreach(($barajar ?? false) ? \App\Support\Formato::barajar($enPantalla) : $enPantalla as $c)
                    @include('partials.campo', ['c' => $c, 'v' => $valores[$c['id']] ?? null])
                @endforeach
            </div>
            </div>
        </section>
    @endforeach

    @if($vehiculo)
        <section class="card" x-data="{ registrada: {{ $yo?->firma_path ? 'true' : 'false' }} }">
            <h2 class="mb-2 font-semibold">Firma del conductor</h2>
            <p class="mb-2 text-sm text-gray-600">{{ $yo->nombre }} · CC {{ $yo->cedula }}. Al firmar declaro que la información es verdadera.</p>
            @if($yo->firma_path)
                <label class="mb-2 flex items-center gap-2 text-sm">
                    <input type="checkbox" name="usar_registrada" value="1" x-model="registrada" class="h-5 w-5 rounded"> Usar mi firma registrada
                </label>
                <img x-show="registrada" src="{{ route('perfil.firma.ver') }}" alt="Mi firma" class="h-24 rounded-lg bg-gray-50 ring-1 ring-gray-200">
            @endif
            <div x-show="!registrada" x-data="firma">
                @include('partials.pad')
            </div>
        </section>
    @endif

    <div class="sticky bottom-20 z-20">
        <button class="btn btn-primario w-full py-3 text-base shadow-lg">{{ $vehiculo ? 'Enviar preoperacional' : 'Guardar y pasar a firmas' }}</button>
    </div>
</form>
@endsection
