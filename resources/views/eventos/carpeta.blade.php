{{-- Fotos del reporte, verificación de peligros reportados y carpeta del accidente (10 etapas). --}}
@php $arch = $e->archivos->groupBy('etapa'); @endphp
<section class="card space-y-2">
    <h2 class="font-semibold">Evidencia fotográfica</h2>
    @if(isset($arch['fotos']))
        <div class="grid grid-cols-3 gap-2">
            @foreach($arch['fotos'] as $f)
                <a href="{{ route('eventos.archivo', [$e, $f]) }}" target="_blank"><img src="{{ route('eventos.archivo', [$e, $f]) }}" alt="Foto {{ $loop->iteration }} del reporte" class="aspect-square w-full rounded-lg object-cover ring-1 ring-gray-200" loading="lazy"></a>
            @endforeach
        </div>
    @else
        <p class="text-sm text-gray-500">El reporte no tiene fotos.</p>
    @endif
    @if($e->estado !== 'cerrado')
        <form method="POST" action="{{ route('eventos.fotos', $e) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">@csrf
            <input name="fotos[]" type="file" accept="image/*" multiple required class="campo flex-1" aria-label="Agregar fotos">
            <button class="btn btn-sec shrink-0">📷 Agregar fotos</button>
        </form>
    @endif
</section>

@if($e->tipo === 'condicion')
    <section class="card space-y-2 text-sm">
        <h2 class="font-semibold">Verificación de SST</h2>
        @if($e->peligro_id)
            <p class="text-green-700">Verificado y registrado en la matriz de peligros.</p>
            @if($gestiona)<a href="{{ route('matrices.edit', ['peligros', $e->peligro_id]) }}" class="text-marca-600 underline">Ver el peligro en la matriz</a>@endif
        @elseif($gestiona)
            <p class="text-gray-600">Revisa el reporte y las fotos. Si el peligro no está en la matriz, regístralo con su valoración (GTC 45).</p>
            <a href="{{ route('matrices.create', ['peligros', 'descripcion' => \Illuminate\Support\Str::limit($e->descripcion, 250, ''), 'zona' => $e->lugar, 'evento_id' => $e->id]) }}" class="btn btn-sec">Registrar en la matriz de peligros</a>
        @else
            <p class="text-gray-600">SST revisará tu reporte y, si corresponde, lo registrará en la matriz de peligros. ¡Gracias por reportar!</p>
        @endif
    </section>
@endif

@if($e->esAccidente())
    @php $carpeta = $e->carpeta(); $faltan = count(array_filter($carpeta, fn ($c) => $c[1] === false)); @endphp
    <section class="card space-y-3" id="carpeta">
        <div class="flex items-center justify-between gap-2">
            <h2 class="font-semibold">Carpeta del accidente</h2>
            <span class="chip {{ $faltan ? 'bg-amber-100 text-amber-800' : 'bg-green-100 text-green-800' }}">{{ $faltan ? "Faltan $faltan" : 'Completa' }}</span>
        </div>
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach($carpeta as $k => [$l, $ok, $detalle])
                <li class="flex items-start gap-2 py-2">
                    <span class="mt-0.5 w-5 shrink-0 text-center font-bold {{ $ok === null ? 'text-gray-400' : ($ok ? 'text-green-700' : 'text-red-700') }}" aria-label="{{ $ok === null ? 'No aplica' : ($ok ? 'Cumple' : 'Falta') }}">{{ $ok === null ? '–' : ($ok ? '✓' : '✗') }}</span>
                    <div class="min-w-0">
                        <p>{{ $l }}@if($ok === null) <span class="text-gray-500">· no aplica</span>@endif</p>
                        @if($detalle && $k !== 'fotos')<p class="text-xs text-gray-500">{{ \Illuminate\Support\Str::limit($detalle, 160) }}</p>@endif
                        @foreach($arch[$k] ?? [] as $f)<a href="{{ route('eventos.archivo', [$e, $f]) }}" class="mr-2 text-xs text-marca-600 underline">{{ $f->nombre }}</a>@endforeach
                    </div>
                </li>
            @endforeach
        </ul>
        @if($gestiona && $e->leccion)
            <form method="POST" action="{{ route('eventos.divulgar', $e) }}">@csrf<button class="text-sm text-marca-600 underline">Divulgar la lección aprendida como mensaje de autocuidado</button></form>
        @endif
        @if($gestiona && $abierto)
            <details @if($faltan) open @endif>
                <summary class="cursor-pointer text-sm font-medium text-marca-600">Completar la carpeta</summary>
                <form method="POST" enctype="multipart/form-data" action="{{ route('eventos.carpeta', $e) }}" class="mt-2 space-y-3">
                    @csrf @method('PUT')
                    <div><label class="etiqueta" for="version_implicado">1. Versión del implicado (en sus palabras)</label>
                        <textarea id="version_implicado" name="version_implicado" rows="3" class="campo">{{ old('version_implicado', $e->version_implicado) }}</textarea></div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @include('partials.input', ['n' => 'eps_reportado_at', 'l' => '4. Fecha del reporte a la EPS', 'v' => $e->eps_reportado_at?->format('Y-m-d'), 't' => 'date'])
                        @include('partials.input', ['n' => 'arl_cierre_at', 'l' => '10. Fecha del cierre administrativo ARL', 'v' => $e->arl_cierre_at?->format('Y-m-d'), 't' => 'date'])
                    </div>
                    <div><label class="etiqueta" for="leccion">7. Lección aprendida</label>
                        <textarea id="leccion" name="leccion" rows="2" class="campo" placeholder="Qué aprendimos y qué debe hacer cada persona para que no se repita">{{ old('leccion', $e->leccion) }}</textarea></div>
                    <div><label class="etiqueta" for="preventivos">9. Planes de acción preventivos que existían antes del AT</label>
                        <textarea id="preventivos" name="preventivos" rows="2" class="campo" placeholder="Inspecciones, capacitaciones o controles vigentes, o «No existían»">{{ old('preventivos', $e->preventivos) }}</textarea></div>
                    <p class="text-sm font-medium">Soportes (PDF, Word o fotos)</p>
                    @foreach(\App\Models\Evento::CARPETA as $k => [$l, $conArchivo])
                        @continue(! $conArchivo)
                        <div><label class="etiqueta" for="s-{{ $k }}">{{ $l }}</label>
                            <input id="s-{{ $k }}" name="soportes[{{ $k }}][]" type="file" multiple class="campo" accept=".pdf,.doc,.docx,image/*">
                            @error("soportes.$k.*")<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror</div>
                    @endforeach
                    <button class="btn btn-primario w-full">Guardar carpeta</button>
                </form>
            </details>
        @endif
    </section>
@endif
