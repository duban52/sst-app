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

    <template x-for="(s, si) in secciones" :key="si">
        <section class="card space-y-3">
            <div class="flex items-center gap-2">
                <input x-model="s.titulo" class="campo font-semibold" placeholder="Título de la sección">
                <button type="button" class="btn btn-sec px-2" @click="mover(secciones, si, -1)" title="Subir">↑</button>
                <button type="button" class="btn btn-sec px-2" @click="mover(secciones, si, 1)" title="Bajar">↓</button>
                <button type="button" class="btn btn-sec px-2 text-red-600" @click="confirm('¿Quitar la sección?') && secciones.splice(si, 1)" title="Quitar">✕</button>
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
                            <span class="block text-xs text-gray-500" x-text="tipos[c.tipo] + (c.critico ? ' · crítico' : '') + (c.memoria ? ' · se recuerda' : '')"></span>
                        </button>
                        <button type="button" class="px-1" @click="mover(s.campos, ci, -1)">↑</button>
                        <button type="button" class="px-1" @click="mover(s.campos, ci, 1)">↓</button>
                        <button type="button" class="px-1 text-red-600" @click="s.campos.splice(ci, 1)">✕</button>
                    </div>
                    <div x-show="abierto" class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                        <label class="sm:col-span-2">Pregunta<input x-model="c.label" @input="if (c._nuevo) c.id = slug(c.label)" class="campo"></label>
                        <label>Tipo<select x-model="c.tipo" class="campo"><template x-for="(l, k) in tipos" :key="k"><option :value="k" x-text="l" :selected="k === c.tipo"></option></template></select></label>
                        <label>Identificador<input x-model="c.id" class="campo font-mono text-xs" :readonly="!c._nuevo"></label>
                        <template x-if="['select', 'multi'].includes(c.tipo)">
                            <div class="grid gap-2 sm:col-span-2 sm:grid-cols-3">
                                <label>Opciones (una por línea)<textarea x-model="c._op" rows="4" class="campo text-sm"></textarea></label>
                                <label x-show="c.tipo === 'select'">Falla<textarea x-model="c._fa" rows="4" class="campo text-sm"></textarea></label>
                                <label x-show="c.tipo === 'select'">Alerta<textarea x-model="c._al" rows="4" class="campo text-sm"></textarea></label>
                            </div>
                        </template>
                        <label class="sm:col-span-2">Ayuda (opcional)<input x-model="c.ayuda" class="campo"></label>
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
        Alpine.data('editor', (def) => ({
            tipos,
            secciones: (def.secciones || []).map((s) => ({
                ...s,
                _op: lineas(s.escala?.opciones), _fa: lineas(s.escala?.fallas), _al: lineas(s.escala?.alertas),
                campos: (s.campos || []).map((c) => ({
                    ...c,
                    memoria: c.memoria ?? DEF_MEM.includes(c.tipo),
                    requerido: c.requerido ?? DEF_REQ.includes(c.tipo),
                    _op: lineas(c.opciones), _fa: lineas(c.fallas), _al: lineas(c.alertas),
                })),
            })),
            slug(t) {
                return t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 40);
            },
            mover(arr, i, d) {
                const j = i + d;
                if (j < 0 || j >= arr.length) return;
                [arr[i], arr[j]] = [arr[j], arr[i]];
            },
            serializar() {
                const { secciones: _s, ...extra } = def;
                return JSON.stringify({
                    ...extra,
                    secciones: this.secciones.map(({ _op, _fa, _al, ...s }) => {
                        const out = { ...s, campos: s.campos.map(({ _nuevo, _op, _fa, _al, ...c }) => {
                            const r = { ...c };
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
