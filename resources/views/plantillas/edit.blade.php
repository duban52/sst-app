@extends('layouts.app')
@section('titulo', 'Editar formato')
@section('contenido')
<form method="POST" action="{{ route('plantillas.update', $p) }}" class="space-y-4"
      x-data="editor(@js(old('definicion') ? json_decode(old('definicion'), true) : $p->definicion))" @submit="$refs.json.value = serializar()">
    @csrf @method('PUT')
    <input type="hidden" name="definicion" x-ref="json">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold">Editar formato</h1>
        <span class="text-sm text-gray-500">Versión actual {{ $p->version }}</span>
    </div>
    <div class="card grid gap-3 sm:grid-cols-2">
        @include('partials.input', ['n' => 'nombre', 'l' => 'Nombre', 'v' => $p->nombre, 'req' => true])
        @include('partials.input', ['n' => 'codigo', 'l' => 'Código del documento', 'v' => $p->codigo])
    </div>

    @unless($p->esPreoperacional())
        <details class="card">
            <summary class="cursor-pointer font-medium">Quién lo diligencia y cómo se aprueba</summary>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <div>
                    <p class="etiqueta">Lo pueden diligenciar</p>
                    <p class="mb-1 text-xs text-gray-500">Si no marcas ninguno, lo diligencian todos los que llenan formatos.</p>
                    <template x-for="(l, k) in roles" :key="k">
                        <label class="flex items-center gap-2 py-1 text-sm"><input type="checkbox" :value="k" x-model="crean" class="h-5 w-5 rounded"> <span x-text="l"></span></label>
                    </template>
                </div>
                <label class="block">
                    <span class="etiqueta">Flujo después de guardarlo</span>
                    <select x-model="flujo" class="campo"><template x-for="(l, k) in flujos" :key="k"><option :value="k" x-text="l" :selected="k === flujo"></option></template></select>
                </label>
            </div>
        </details>
    @endunless

    @if($enlazado)
        <div class="card bg-blue-50 text-sm text-blue-800">
            <p class="font-semibold">Enlazado con: {{ $enlazado->nombre }}</p>
            <p>Al crear uno desde el otro, se traen las respuestas de las preguntas que tienen el <b>mismo identificador</b> en los dos formatos
                (y los trabajadores ejecutores ↔ autorizados). Si agregas una pregunta nueva y quieres que pase, créala en ambos con el mismo identificador.
                Hoy pasan <b x-text="secciones.flatMap((s) => s.campos).filter((c) => enlazada(c)).length"></b> preguntas.</p>
        </div>
        <datalist id="ids-enlazados">
            @foreach($camposEnlazado as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach
        </datalist>
    @endif

    <template x-for="(s, si) in secciones" :key="si">
        <section class="card space-y-3">
            <div class="flex items-center gap-2">
                <input x-model="s.titulo" class="campo font-semibold" placeholder="Título de la sección">
                <button type="button" class="btn btn-sec px-2" @click="mover(secciones, si, -1)" title="Subir">↑</button>
                <button type="button" class="btn btn-sec px-2" @click="mover(secciones, si, 1)" title="Bajar">↓</button>
                <button type="button" class="btn btn-sec px-2 text-red-600" x-show="!s.campos.some((c) => esSistema(c))" @click="confirm('¿Quitar la sección con todas sus preguntas?') && secciones.splice(si, 1)" title="Quitar">✕</button>
            </div>
            <details class="rounded-lg bg-gray-50 p-3 text-sm">
                <summary class="cursor-pointer font-medium">Escala de los ítems de inspección de esta sección</summary>
                <div class="mt-2 grid gap-2 sm:grid-cols-3">
                    <label>Opciones (una por línea)<textarea x-model="s._op" rows="4" class="campo text-sm"></textarea></label>
                    <label>Cuáles son falla<textarea x-model="s._fa" rows="4" class="campo text-sm"></textarea></label>
                    <label>Cuáles son alerta<textarea x-model="s._al" rows="4" class="campo text-sm"></textarea></label>
                </div>
            </details>

            <template x-for="(c, ci) in s.campos" :key="ci">
                <div class="rounded-lg p-3 ring-1 ring-gray-200" x-data="{ abierto: !c.label }">
                    <div class="flex items-center gap-2">
                        <button type="button" class="flex-1 text-left text-sm" @click="abierto = !abierto">
                            <span class="font-medium" x-text="c.label || 'Nueva pregunta'"></span>
                            <span class="block text-xs text-gray-500" x-text="tipos[c.tipo] + (c.critico ? ' · crítico' : '') + (c.memoria ? ' · se recuerda' : '') + (c._siCampo ? ' · condicional' : '')"></span>
                            <span class="mt-1 flex flex-wrap gap-1">
                                <span x-show="esSistema(c)" class="chip bg-gray-100 text-gray-600" title="Lo usan reportes o enlaces: se puede cambiar el texto, no quitar">🔒 Del sistema</span>
                                <span x-show="enlazada(c)" class="chip bg-blue-50 text-blue-800">↔ Pasa a {{ $enlazado?->clave === 'alturas' ? 'permiso de alturas' : 'ATS' }}</span>
                            </span>
                        </button>
                        <button type="button" class="px-1" @click="mover(s.campos, ci, -1)">↑</button>
                        <button type="button" class="px-1" @click="mover(s.campos, ci, 1)">↓</button>
                        <button type="button" class="px-1 text-red-600" x-show="!esSistema(c)" @click="confirm('¿Quitar «' + (c.label || 'la pregunta') + '»? Lo ya diligenciado la conserva.') && s.campos.splice(ci, 1)" title="Quitar">✕</button>
                    </div>
                    <div x-show="abierto" class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                        <p x-show="esSistema(c)" class="rounded-lg bg-gray-50 p-2 text-xs text-gray-600 sm:col-span-2"
                           x-text="'Campo del sistema: lo usa ' + sistema[c.id]?.para + '. Puedes cambiar el texto, la ayuda y moverlo, pero no quitarlo ni cambiar su tipo' + (sistema[c.id]?.opciones ? ' ni quitar las opciones ' + sistema[c.id].opciones.join(', ') : '') + '.'"></p>
                        <label class="sm:col-span-2">Pregunta<input x-model="c.label" @input="if (c._nuevo && !c._idManual) c.id = slug(c.label)" class="campo"></label>
                        <label>Tipo<select x-model="c.tipo" class="campo" :disabled="esSistema(c)"><template x-for="(l, k) in tipos" :key="k"><option :value="k" x-text="l" :selected="k === c.tipo"></option></template></select></label>
                        <label>Identificador<input x-model="c.id" @input="c._idManual = true" class="campo font-mono text-xs" :readonly="!c._nuevo" @if($enlazado) list="ids-enlazados" @endif>
                            @if($enlazado)<span x-show="c._nuevo" class="block text-xs text-gray-500">Para que la respuesta pase al otro formato, elige el identificador de su pregunta.</span>@endif
                        </label>
                        <template x-if="['select', 'multi'].includes(c.tipo)">
                            <div class="grid gap-2 sm:col-span-2 sm:grid-cols-3">
                                <label>Opciones (una por línea)<textarea x-model="c._op" rows="4" class="campo text-sm"></textarea></label>
                                <label x-show="c.tipo === 'select'">Falla<textarea x-model="c._fa" rows="4" class="campo text-sm"></textarea></label>
                                <label x-show="c.tipo === 'select'">Alerta<textarea x-model="c._al" rows="4" class="campo text-sm"></textarea></label>
                            </div>
                        </template>
                        <label class="sm:col-span-2">Ayuda (opcional)<input x-model="c.ayuda" class="campo"></label>
                        <div class="rounded-lg bg-gray-50 p-2 sm:col-span-2">
                            <label class="flex items-center gap-2"><input type="checkbox" :checked="!!c._siCampo" @change="c._siCampo = $event.target.checked ? (fuentes(c)[0]?.id || '') : ''; c._siValores = []" class="h-5 w-5 rounded" :disabled="!fuentes(c).length">
                                Mostrar solo según la respuesta de otra pregunta</label>
                            <div x-show="c._siCampo" class="mt-2 grid gap-2 sm:grid-cols-2">
                                <label>Depende de<select x-model="c._siCampo" @change="c._siValores = []" class="campo"><template x-for="f in fuentes(c)" :key="f.id"><option :value="f.id" x-text="f.label" :selected="f.id === c._siCampo"></option></template></select></label>
                                <div><span class="text-xs text-gray-600">Se muestra cuando la respuesta es</span>
                                    <template x-for="op in opcionesDe(c._siCampo)" :key="op">
                                        <label class="flex items-center gap-2 py-0.5"><input type="checkbox" :value="op" x-model="c._siValores" class="h-4 w-4 rounded"> <span x-text="op"></span></label>
                                    </template>
                                </div>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-4 sm:col-span-2">
                            <label class="flex items-center gap-2"><input type="checkbox" x-model="c.requerido" class="h-5 w-5 rounded"> Obligatoria</label>
                            <label class="flex items-center gap-2"><input type="checkbox" x-model="c.memoria" class="h-5 w-5 rounded"> Recordar respuesta anterior</label>
                            <label class="flex items-center gap-2" x-show="['check', 'select'].includes(c.tipo)"><input type="checkbox" x-model="c.critico" class="h-5 w-5 rounded"> Crítico (una falla impide operar)</label>
                        </div>
                    </div>
                </div>
            </template>
            <button type="button" class="btn btn-sec w-full" @click="s.campos.push({ _nuevo: true, id: '', label: '', tipo: 'check', requerido: true, memoria: true, critico: false, _op: '', _fa: '', _al: '' })">+ Agregar pregunta</button>
        </section>
    </template>
    <button type="button" class="btn btn-sec w-full" @click="secciones.push({ titulo: '', campos: [], _op: '', _fa: '', _al: '' })">+ Agregar sección</button>

    <div class="sticky bottom-20 z-20 flex gap-2">
        <button class="btn btn-primario flex-1 shadow-lg">Guardar nueva versión</button>
    </div>
</form>
@if(isset(\App\Support\PlantillasBase::todas()[$p->clave]))
<form method="POST" action="{{ route('plantillas.restaurar', $p) }}" class="mt-4" onsubmit="return confirm('Se reemplazará el formato por el original. ¿Continuar?')">@csrf
    <button class="text-sm text-gray-500 underline">Restaurar formato original</button>
</form>
@endif

<script>
    document.addEventListener('alpine:init', () => {
        const lineas = (a) => (a || []).join('\n');
        const lista = (t) => (t || '').split('\n').map((x) => x.trim()).filter(Boolean);
        const tipos = @js($tipos);
        const DEF_MEM = ['check', 'multi', 'trabajadores', 'persona', 'pasos'];
        const DEF_REQ = ['check', 'select', 'trabajadores'];
        const sistema = @js((object) $sistema);
        const enlazados = @js((object) $camposEnlazado);
        const equivalentes = @js($equivalentes);
        Alpine.data('editor', (def) => ({
            tipos,
            sistema,
            roles: @js($roles),
            flujos: @js($flujos),
            crean: [...(def.crean || [])],
            flujo: def.flujo || 'aprobacion',
            secciones: (def.secciones || []).map((s) => ({
                ...s,
                _op: lineas(s.escala?.opciones), _fa: lineas(s.escala?.fallas), _al: lineas(s.escala?.alertas),
                campos: (s.campos || []).map((c) => ({
                    ...c,
                    memoria: c.memoria ?? DEF_MEM.includes(c.tipo),
                    requerido: c.requerido ?? DEF_REQ.includes(c.tipo),
                    _op: lineas(c.opciones), _fa: lineas(c.fallas), _al: lineas(c.alertas),
                    _siCampo: c.si ? c.si[0] : '', _siValores: c.si ? [].concat(c.si[1]) : [],
                })),
            })),
            esSistema(c) {
                return !c._nuevo && !!sistema[c.id];
            },
            enlazada(c) {
                return !!c.id && (c.id in enlazados || (equivalentes[c.id] && equivalentes[c.id] in enlazados));
            },
            /** Preguntas de selección de las que puede depender otra (se muestran según la opción marcada). */
            fuentes(c) {
                return this.secciones.flatMap((s) => s.campos).filter((f) => f !== c && f.id && ['select', 'check'].includes(f.tipo));
            },
            opcionesDe(id) {
                for (const s of this.secciones) {
                    const f = s.campos.find((x) => x.id === id);
                    if (f) return f.tipo === 'check' ? (lista(s._op).length ? lista(s._op) : ['Cumple', 'No cumple']) : lista(f._op);
                }
                return [];
            },
            slug(t) {
                return t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 40);
            },
            mover(arr, i, d) {
                const j = i + d;
                if (j < 0 || j >= arr.length) return;
                [arr[i], arr[j]] = [arr[j], arr[i]];
            },
            serializar() {
                const { secciones: _s, crean: _c, flujo: _f, ...extra } = def;
                return JSON.stringify({
                    ...extra,
                    ...(this.crean.length ? { crean: this.crean } : {}),
                    ...(def.flujo || this.flujo !== 'aprobacion' ? { flujo: this.flujo } : {}),
                    secciones: this.secciones.map(({ _op, _fa, _al, ...s }) => {
                        const out = { ...s, campos: s.campos.map(({ _nuevo, _op, _fa, _al, _siCampo, _siValores, _idManual, ...c }) => {
                            const r = { ...c };
                            delete r.si;
                            if (_siCampo && _siValores.length) r.si = [_siCampo, _siValores.length === 1 ? _siValores[0] : _siValores];
                            delete r.opciones; delete r.fallas; delete r.alertas;
                            if (['select', 'multi'].includes(c.tipo)) {
                                r.opciones = lista(_op);
                                if (c.tipo === 'select') { r.fallas = lista(_fa); r.alertas = lista(_al); }
                            }
                            if (!r.ayuda) delete r.ayuda;
                            return r;
                        }) };
                        delete out.escala;
                        if (lista(_op).length) out.escala = { opciones: lista(_op), fallas: lista(_fa), alertas: lista(_al) };
                        return out;
                    }),
                });
            },
        }));
    });
</script>
@endsection
