{{-- Foto del usuario o sus iniciales. Recibe $usuario y $tam (clases de tamaño). --}}
@if($usuario->foto_path)
    <img src="{{ route('perfil.foto', $usuario) }}?{{ crc32($usuario->foto_path) }}" alt="" class="{{ $tam }} rounded-full bg-white object-cover">
@else
    <span class="{{ $tam }} flex items-center justify-center rounded-full {{ $fondo ?? 'bg-white' }} font-semibold text-marca-700" aria-hidden="true">{{ \Illuminate\Support\Str::of($usuario->name)->explode(' ')->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode('') }}</span>
@endif
