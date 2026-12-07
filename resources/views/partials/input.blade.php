{{-- @include('partials.input', ['n' => 'campo', 'l' => 'Etiqueta', 'v' => valor, 't' => 'text', 'req' => true]) --}}
<div>
    <label class="etiqueta" for="i-{{ $n }}">{{ $l }}</label>
    <input id="i-{{ $n }}" name="{{ $n }}" type="{{ $t ?? 'text' }}" value="{{ old($n, $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v) }}"
           class="campo" @if(!empty($req)) required @endif @if(($t ?? '') === 'number') inputmode="numeric" @endif>
    @error($n)<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
</div>
