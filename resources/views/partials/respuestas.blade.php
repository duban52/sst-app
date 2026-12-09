{{-- Respuestas de un registro en solo lectura. Recibe $r (Registro) y $nombres (id => nombre trabajador). --}}
@php
    $campos = collect(\App\Support\Formato::campos($r->definicion))->groupBy('seccion');
    $fmt = function ($c, $v) use ($nombres) {
        if ($v === null || $v === '' || $v === []) return '—';
        return match ($c['tipo']) {
            'trabajadores' => collect($v)->map(fn ($id) => $nombres[$id] ?? "#$id")->implode(', '),
            'persona' => $nombres[$v] ?? "#$v",
            'multi' => implode(', ', (array) $v),
            'date' => \Illuminate\Support\Carbon::parse($v)->format('d/m/Y'),
            'actividad' => $r->respuestas[$c['id'].'__txt'] ?? "#$v",
            default => is_array($v) ? '' : $v,
        };
    };
@endphp
@foreach($r->definicion['secciones'] as $i => $sec)
    <section class="mb-3 break-inside-avoid">
        <h3 class="mb-1 bg-gray-100 px-2 py-1 text-sm font-semibold uppercase tracking-wide text-gray-700">{{ $sec['titulo'] }}</h3>
        <table class="w-full text-sm">
            @foreach($campos[$i] ?? [] as $c)
                @php $v = $r->respuestas[$c['id']] ?? null; @endphp
                @if($c['tipo'] === 'archivo')
                    <tr class="border-b border-gray-100 align-top"><td class="w-3/5 py-1 pr-2 text-gray-600">{{ $c['label'] }}</td><td class="py-1">
                        @forelse((array) $v as $n => $a)
                            @if(request()->routeIs('registros.show') && preg_match('/\.(jpe?g|png|webp)$/i', $a['path'] ?? ''))
                                <a href="{{ route('registros.archivo', [$r, $c['id'], $n]) }}" target="_blank"><img src="{{ route('registros.archivo', [$r, $c['id'], $n]) }}" alt="{{ $a['nombre'] }}" class="mb-1 mr-1 inline-block h-20 w-20 rounded object-cover ring-1 ring-gray-200" loading="lazy"></a>
                            @else
                                <a href="{{ route('registros.archivo', [$r, $c['id'], $n]) }}" class="block text-marca-600 underline">{{ $a['nombre'] }}</a>
                            @endif
                        @empty — @endforelse
                    </td></tr>
                @elseif($c['tipo'] === 'pasos')
                    <tr><td colspan="2" class="py-1">
                        <table class="w-full border text-xs">
                            <tr class="bg-gray-50"><th class="border p-1">No.</th><th class="border p-1 text-left">Paso a paso</th><th class="border p-1">Peligros</th><th class="border p-1 text-left">Controles</th></tr>
                            @foreach((array) $v as $n => $p)
                                <tr><td class="border p-1 text-center">{{ $n + 1 }}</td><td class="border p-1">{{ $p['paso'] ?? '' }}</td><td class="border p-1 text-center">{{ $p['peligros'] ?? '' }}</td><td class="border p-1">{{ $p['controles'] ?? '' }}</td></tr>
                            @endforeach
                        </table>
                    </td></tr>
                @else
                    @php $mal = in_array($v, $c['fallas'], true) ? 'text-red-700 font-semibold' : (in_array($v, $c['alertas'], true) ? 'text-amber-700 font-semibold' : ''); @endphp
                    <tr class="border-b border-gray-100 align-top">
                        <td class="w-3/5 py-1 pr-2 text-gray-600">{{ $c['label'] }}</td>
                        <td class="py-1 {{ $mal }}">
                            {{ $fmt($c, $v) }}
                            @if(!empty($r->respuestas[$c['id'].'__obs']))<span class="block text-xs font-normal text-gray-700">Obs.: {{ $r->respuestas[$c['id'].'__obs'] }}</span>@endif
                        </td>
                    </tr>
                @endif
            @endforeach
        </table>
    </section>
@endforeach
