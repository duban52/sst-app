@extends('layouts.app')
@section('titulo', $def['titulo'])
@section('contenido')
<div class="mx-auto max-w-xl space-y-4">
<form method="POST" enctype="multipart/form-data" action="{{ $fila->exists ? route('matrices.update', [$tipo, $fila->id]) : route('matrices.store', $tipo) }}" class="space-y-4">
    @csrf @if($fila->exists) @method('PUT') @endif
    @if(request('evento_id'))<input type="hidden" name="evento_id" value="{{ (int) request('evento_id') }}">@endif
    <h1 class="text-xl font-bold">{{ $fila->exists ? 'Editar' : 'Nuevo' }}: {{ $def['singular'] }}</h1>
    <p class="text-sm text-gray-500">{{ $def['titulo'] }}</p>
    @if($fila->exists && isset($def['enlace'])) @php [$et, $eu] = $def['enlace']($fila); @endphp <a href="{{ $eu }}" class="btn btn-sec">{{ $et }}</a> @endif
    <div class="card space-y-3">
        @foreach($def['campos'] as $n => $c)
            @php [$l, $t] = $c; $req = !empty($c[3]); $v = old($n, $fila->$n instanceof \DateTimeInterface ? $fila->$n->format('Y-m-d') : $fila->$n); @endphp
            @if($t === 'bool')
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="{{ $n }}" value="1" @checked($v) class="h-5 w-5 rounded"> {{ $l }}</label>
            @else
                <div>
                    <label class="etiqueta" for="i-{{ $n }}">{{ $l }}@if($req) *@endif</label>
                    @if($t === 'select' || $t === 'trabajador')
                        <select id="i-{{ $n }}" name="{{ $n }}" class="campo" @if($req) required @endif>
                            <option value="">Elegir…</option>
                            @foreach($t === 'trabajador' ? $trabajadores : $c[2] as $k => $o)<option value="{{ $k }}" @selected((string) $v === (string) $k)>{{ $o }}</option>@endforeach
                        </select>
                    @elseif($t === 'archivo')
                        <input id="i-{{ $n }}" name="{{ $n }}" type="file" class="campo" accept=".pdf,.doc,.docx,.xls,.xlsx,image/*">
                        @if($fila->$n)<a href="{{ route('matrices.archivo', [$tipo, $fila->id, $n]) }}" class="text-sm text-marca-600 underline">Ver archivo cargado</a>@endif
                    @elseif($t === 'textarea')
                        <textarea id="i-{{ $n }}" name="{{ $n }}" rows="2" class="campo" @if($req) required @endif>{{ $v }}</textarea>
                    @else
                        <input id="i-{{ $n }}" name="{{ $n }}" type="{{ $t }}" value="{{ $v }}" class="campo" @if($req) required @endif @if($t === 'number') inputmode="numeric" min="0" @endif>
                    @endif
                    @error($n)<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                </div>
            @endif
        @endforeach
    </div>
    <button class="btn btn-primario w-full">Guardar</button>
</form>
@if($fila->exists && in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, class_uses_recursive($fila)))
    <form method="POST" action="{{ route('matrices.destroy', [$tipo, $fila->id]) }}" onsubmit="return confirm('¿Retirar esta fila de la matriz? Queda guardada en el historial.')">
        @csrf @method('DELETE')<button class="w-full text-sm text-red-700 underline">Retirar de la matriz</button>
    </form>
@endif
</div>
@endsection
