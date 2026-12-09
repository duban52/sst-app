{{-- Un campo de formato. Recibe $c (campo con defaults), $v (valor actual), $valores, $trabajadores --}}
@php
    $id = $c['id'];
    $nombre = "r[$id]";
    // Un campo condicional ('si') no lleva required en el navegador: mientras está oculto bloquearía el envío; lo valida el servidor.
    $req = $c['requerido'] && !isset($c['si']) ? 'required' : '';
    $marcar = array_merge($c['fallas'], $c['alertas']);
@endphp
@php [$siCampo, $siValor] = $c['si'] ?? [null, null]; @endphp
{{-- 'si' => [campo, valor o valores]: solo se muestra cuando ese otro campo tiene ese valor (o aún no se ha elegido). --}}
<div class="py-3" id="campo-{{ $id }}" @if($siCampo) x-data="{ ver: true }" x-show="ver"
     x-init="const f = $el.closest('form'); const upd = () => ver = [...@js((array) $siValor), undefined].includes(f.querySelector('[name=&quot;r[{{ $siCampo }}]&quot;]:checked')?.value); f.addEventListener('change', upd); upd()" @endif>
    @if(in_array($c['tipo'], ['check', 'select']))
        <div x-data="{ v: @js($v) }">
            <p class="etiqueta">{{ $c['label'] }} @if(!empty($c['critico']))<span class="chip bg-red-100 text-red-700">crítico</span>@endif</p>
            @if(!empty($c['ayuda']))<p class="-mt-1 mb-2 text-xs text-gray-500">{{ $c['ayuda'] }}</p>@endif
            <div class="{{ count($c['opciones']) > 4 ? 'grid grid-cols-1 gap-1.5 sm:grid-cols-2' : 'flex flex-wrap gap-1.5' }}" role="radiogroup">
                @foreach($c['opciones'] as $i => $op)
                    @php $color = in_array($op, $c['fallas']) ? 'bg-red-600 text-white ring-red-600' : (in_array($op, $c['alertas']) ? 'bg-amber-500 text-white ring-amber-500' : 'bg-green-600 text-white ring-green-600'); @endphp
                    <label class="opcion" :class="v === @js($op) ? '{{ $color }}' : 'bg-white'">
                        <input type="radio" class="sr-only" name="{{ $nombre }}" value="{{ $op }}" x-model="v" {{ $req }} @if($i === 0) data-primera @endif>
                        {{ $op }}
                    </label>
                @endforeach
            </div>
            @if($marcar)
                <div x-show="@js($marcar).includes(v)" x-cloak class="mt-2">
                    <textarea name="r[{{ $id }}__obs]" rows="2" class="campo text-sm" placeholder="Describe la novedad (obligatorio)"
                              :required="@js($marcar).includes(v)">{{ $valores[$id.'__obs'] ?? '' }}</textarea>
                </div>
            @endif
        </div>

    @elseif($c['tipo'] === 'multi')
        <fieldset>
            <legend class="etiqueta">{{ $c['label'] }}</legend>
            <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                @foreach($c['opciones'] as $op)
                    <label class="flex min-h-11 items-center gap-3 rounded-lg bg-white px-3 py-2 text-sm ring-1 ring-gray-300 has-[:checked]:bg-marca-50 has-[:checked]:ring-marca-600">
                        <input type="checkbox" name="{{ $nombre }}[]" value="{{ $op }}" class="h-5 w-5 shrink-0 rounded" @checked(in_array($op, (array) $v))>
                        {{ $op }}
                    </label>
                @endforeach
            </div>
        </fieldset>

    @elseif($c['tipo'] === 'trabajadores')
        @php
            // En alturas no se precargan trabajadores que hoy no están habilitados.
            $sel = array_map('intval', (array) $v);
            if (!empty($c['alturas'])) {
                $sel = array_values(array_filter($sel, fn ($tid) => ($t = $trabajadores->firstWhere('id', $tid)) && !$t->impedimentosAlturas()));
            }
        @endphp
        <div x-data="{ q: '', sel: @js($sel) }">
            <p class="etiqueta">{{ $c['label'] }} <span class="chip bg-marca-50 text-marca-700" x-text="sel.length + ' seleccionados'"></span></p>
            <input type="search" x-model="q" placeholder="Buscar por nombre o cédula" class="campo mb-2">
            <div class="max-h-80 space-y-1.5 overflow-y-auto rounded-lg">
                @foreach($trabajadores as $t)
                    @php $impide = !empty($c['alturas']) ? $t->impedimentosAlturas() : []; @endphp
                    <label x-show="!q || @js(mb_strtolower($t->nombre.' '.$t->cedula)).includes(q.toLowerCase())"
                           class="flex min-h-11 items-center gap-3 rounded-lg bg-white px-3 py-2 text-sm ring-1 ring-gray-300 has-[:checked]:bg-marca-50 has-[:checked]:ring-marca-600 {{ $impide ? 'opacity-60' : '' }}">
                        <input type="checkbox" name="{{ $nombre }}[]" value="{{ $t->id }}" x-model.number="sel" class="h-5 w-5 shrink-0 rounded" @disabled($impide)>
                        <span class="flex-1">
                            <span class="font-medium">{{ $t->nombre }}</span>
                            <span class="block text-xs text-gray-500">{{ $t->cedula }} · {{ $t->cargo }}</span>
                            @if($impide)<span class="block text-xs text-red-700">No habilitado: {{ implode(', ', $impide) }}</span>@endif
                        </span>
                    </label>
                @endforeach
            </div>
        </div>

    @elseif($c['tipo'] === 'persona')
        <label class="etiqueta" for="f-{{ $id }}">{{ $c['label'] }}</label>
        <select id="f-{{ $id }}" name="{{ $nombre }}" class="campo" {{ $req }}>
            <option value="">— Seleccionar —</option>
            @foreach($trabajadores as $t)
                <option value="{{ $t->id }}" @selected((int) $v === $t->id)>{{ $t->nombre }} · {{ $t->cargo }}</option>
            @endforeach
        </select>

    @elseif($c['tipo'] === 'pasos')
        <div x-data="{ filas: @js(array_values((array) $v) ?: [['paso' => '', 'peligros' => '', 'controles' => '']]) }">
            <p class="etiqueta">{{ $c['label'] }}</p>
            <template x-for="(f, i) in filas" :key="i">
                <div class="mb-2 space-y-2 rounded-lg bg-gray-50 p-3 ring-1 ring-gray-200">
                    <div class="flex items-center justify-between text-xs font-semibold text-gray-500">
                        <span x-text="'Paso ' + (i + 1)"></span>
                        <button type="button" class="text-red-600" @click="filas.splice(i, 1)" x-show="filas.length > 1">Quitar</button>
                    </div>
                    <textarea :name="`r[{{ $id }}][${i}][paso]`" x-model="f.paso" rows="2" class="campo text-sm" placeholder="Actividad"></textarea>
                    <input :name="`r[{{ $id }}][${i}][peligros]`" x-model="f.peligros" class="campo text-sm" placeholder="Peligros (números del catálogo)" inputmode="text">
                    <textarea :name="`r[{{ $id }}][${i}][controles]`" x-model="f.controles" rows="2" class="campo text-sm" placeholder="Medidas de control"></textarea>
                </div>
            </template>
            <button type="button" class="btn btn-sec w-full" @click="filas.push({ paso: '', peligros: '', controles: '' })">+ Agregar paso</button>
        </div>

    @elseif($c['tipo'] === 'archivo')
        <label class="etiqueta" for="f-{{ $id }}">{{ $c['label'] }}</label>
        <input id="f-{{ $id }}" name="{{ $nombre }}[]" type="file" multiple accept="image/*,application/pdf" class="campo" {{ $req }}>
        <p class="mt-1 text-xs text-gray-500">Fotos o PDF, hasta 6 archivos de 10 MB.</p>

    @elseif($c['tipo'] === 'actividad')
        <label class="etiqueta" for="f-{{ $id }}">{{ $c['label'] }}</label>
        <select id="f-{{ $id }}" name="{{ $nombre }}" class="campo" {{ $req }}>
            <option value="">— No está en el plan —</option>
            @foreach($actividades ?? [] as $aid => $nombreActividad)
                <option value="{{ $aid }}" @selected((int) $v === $aid)>{{ $nombreActividad }}</option>
            @endforeach
        </select>

    @elseif($c['tipo'] === 'textarea')
        <label class="etiqueta" for="f-{{ $id }}">{{ $c['label'] }}</label>
        <textarea id="f-{{ $id }}" name="{{ $nombre }}" rows="3" class="campo" {{ $req }}>{{ $v }}</textarea>

    @else
        <label class="etiqueta" for="f-{{ $id }}">{{ $c['label'] }}</label>
        <input id="f-{{ $id }}" name="{{ $nombre }}" value="{{ is_array($v) ? '' : $v }}" class="campo" {{ $req }}
               type="{{ ['number' => 'number', 'date' => 'date', 'time' => 'time'][$c['tipo']] ?? 'text' }}"
               @if($c['tipo'] === 'number') inputmode="decimal" step="any" @endif>
    @endif

    @if(!in_array($c['tipo'], ['check', 'select']) && !empty($c['ayuda']))
        <p class="mt-1 text-xs text-gray-500">{{ $c['ayuda'] }}</p>
    @endif
    @error("r.$id")<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
    @error("r.$id.*")<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
    @error("r.{$id}__obs")<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
</div>
