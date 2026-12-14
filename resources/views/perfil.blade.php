@extends('layouts.app')
@section('titulo', 'Mi perfil')
@section('contenido')
<div class="mx-auto max-w-xl space-y-4">
    <h1 class="text-xl font-bold">Mi perfil</h1>
    <div class="card flex items-center gap-4 text-sm">
        @include('partials.avatar', ['usuario' => $user, 'tam' => 'h-20 w-20 shrink-0 text-2xl', 'fondo' => 'bg-marca-50 ring-1 ring-marca-600/30'])
        <div class="min-w-0">
            <p class="text-base font-semibold">{{ $user->name }}</p>
            <p class="text-gray-600">{{ $user->email }} · {{ \App\Models\User::ROLES[$user->rol] }}</p>
            @if($yo)<p class="text-gray-600">CC {{ $yo->cedula }} · {{ $yo->cargo }}</p>@endif
            @if($user->presentacion)<p class="mt-1 text-gray-700">{{ $user->presentacion }}</p>@endif
        </div>
    </div>

    <section class="card space-y-3" x-data="{ abierto: {{ $errors->hasAny(['foto', 'telefono', 'direccion', 'fecha_nacimiento', 'rh', 'contacto_emergencia', 'telefono_emergencia', 'presentacion']) ? 'true' : 'false' }} }">
        <button type="button" class="flex w-full items-center justify-between text-left" @click="abierto = !abierto" :aria-expanded="abierto">
            <span><span class="block font-semibold">Mi foto y mis datos</span><span class="text-sm text-gray-600">Opcional. El RH y el contacto de emergencia ayudan a la brigada si te pasa algo.</span></span>
            <span class="text-marca-600" x-text="abierto ? 'Cerrar' : 'Editar'"></span>
        </button>
        <form x-show="abierto" x-cloak method="POST" action="{{ route('perfil.datos') }}" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-2">@csrf @method('PUT')
            <div class="sm:col-span-2">
                <label class="etiqueta" for="foto">Foto de perfil</label>
                <input id="foto" name="foto" type="file" accept="image/*" class="campo">
                @if($user->foto_path)<label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" name="quitar_foto" value="1" class="h-4 w-4 rounded"> Quitar la foto actual</label>@endif
                @error('foto')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            </div>
            @include('partials.input', ['n' => 'telefono', 'l' => 'Teléfono celular', 'v' => $user->telefono ?? $yo?->telefono, 't' => 'tel'])
            @include('partials.input', ['n' => 'fecha_nacimiento', 'l' => 'Fecha de nacimiento', 'v' => $user->fecha_nacimiento?->toDateString(), 't' => 'date'])
            <div class="sm:col-span-2">@include('partials.input', ['n' => 'direccion', 'l' => 'Dirección de residencia', 'v' => $user->direccion])</div>
            <div>
                <label class="etiqueta" for="rh">Grupo sanguíneo (RH)</label>
                <select id="rh" name="rh" class="campo"><option value="">—</option>
                    @foreach(['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'] as $rh)<option @selected(old('rh', $user->rh) === $rh)>{{ $rh }}</option>@endforeach</select>
            </div>
            <div></div>
            @include('partials.input', ['n' => 'contacto_emergencia', 'l' => 'Contacto de emergencia', 'v' => $user->contacto_emergencia])
            @include('partials.input', ['n' => 'telefono_emergencia', 'l' => 'Teléfono del contacto', 'v' => $user->telefono_emergencia, 't' => 'tel'])
            <div class="sm:col-span-2">
                <label class="etiqueta" for="presentacion">Sobre mí</label>
                <textarea id="presentacion" name="presentacion" rows="2" maxlength="500" class="campo" placeholder="Una frase sobre ti, tu experiencia o tus intereses">{{ old('presentacion', $user->presentacion) }}</textarea>
            </div>
            <button class="btn btn-primario sm:col-span-2">Guardar mis datos</button>
        </form>
    </section>

    @if($yo || $user->empresa_id)
        <section class="card space-y-3">
            <h2 class="font-semibold">Mi firma registrada</h2>
            <p class="text-sm text-gray-600">Dibújala una vez y luego firma tus preoperacionales, permisos y aprobaciones con un toque.</p>
            @if($yo?->firma_path)
                <img src="{{ route('perfil.firma.ver') }}?{{ crc32($yo->firma_path . $yo->updated_at) }}" alt="Mi firma" class="h-24 rounded-lg bg-gray-50 ring-1 ring-gray-200">
            @endif
            <form method="POST" action="{{ route('perfil.firma') }}" x-data="firma" class="space-y-2">@csrf
                @unless($yo)
                    <p class="text-sm text-gray-600">Tu usuario aún no está vinculado a la lista de trabajadores. Escribe tu cédula para vincularlo: si ya estás en la lista, usamos ese registro; si no, te agregamos.</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @include('partials.input', ['n' => 'cedula', 'l' => 'Cédula', 'v' => null, 't' => 'text', 'req' => true])
                        @include('partials.input', ['n' => 'cargo', 'l' => 'Cargo (opcional)', 'v' => null, 't' => 'text'])
                    </div>
                @endunless
                @include('partials.pad')
                <button class="btn btn-primario w-full">{{ $yo?->firma_path ? 'Reemplazar firma' : 'Guardar firma' }}</button>
            </form>
        </section>
    @endif

    <h2 id="seguridad" class="pt-2 text-lg font-bold">Contraseña y seguridad</h2>
    <section class="card">
        <h2 class="mb-1 font-semibold">App autenticadora</h2>
        <p class="mb-3 text-sm text-gray-600">
            @if($user->autenticadorActivo()) Activa desde {{ $user->totp_activado_at->format('d/m/Y') }}: al ingresar te pedimos el código de 6 dígitos de la app.
            @else Google Authenticator, Microsoft Authenticator o similar. {{ $user->requiereAutenticador() ? 'Obligatoria para tu rol.' : 'Más segura que el código al correo.' }} @endif
        </p>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('seguridad.autenticador') }}" class="btn {{ $user->autenticadorActivo() ? 'btn-sec' : 'btn-primario' }}">{{ $user->autenticadorActivo() ? 'Cambiar de celular' : 'Configurar' }}</a>
            @if($user->autenticadorActivo() && ! $user->requiereAutenticador())
                <form method="POST" action="{{ route('seguridad.autenticador') }}" class="flex gap-2">@csrf @method('DELETE')
                    <input name="actual" type="password" required class="campo" placeholder="Contraseña actual" autocomplete="current-password" aria-label="Contraseña actual para desactivar la app">
                    <button class="btn btn-sec shrink-0">Desactivar</button>
                </form>
            @endif
        </div>
    </section>

    @unless($user->requiereAutenticador())
    <section class="card">
        <h2 class="mb-1 font-semibold">Verificación en dos pasos</h2>
        <p class="mb-3 text-sm text-gray-600">{{ $user->dos_factores ? 'Activa: al ingresar te pedimos un código que llega a tu correo.' : 'Además de la contraseña, te pedimos un código que llega a tu correo. Recomendada para administradores.' }}</p>
        <form method="POST" action="{{ route('perfil.2fa') }}" class="flex gap-2">@csrf
            <input name="actual" type="password" required class="campo" placeholder="Contraseña actual" autocomplete="current-password" aria-label="Contraseña actual">
            <button class="btn {{ $user->dos_factores ? 'btn-sec' : 'btn-primario' }} shrink-0">{{ $user->dos_factores ? 'Desactivar' : 'Activar' }}</button>
        </form>
        @error('actual')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
    </section>
    @endunless

    @if($confiables->isNotEmpty())
    <section class="card">
        <h2 class="mb-1 font-semibold">Dispositivos de confianza</h2>
        <p class="mb-3 text-sm text-gray-600">En {{ $confiables->count() === 1 ? 'este dispositivo' : 'estos dispositivos' }} no te pedimos el código de verificación hasta la fecha indicada.</p>
        <ul class="mb-3 space-y-1 text-sm text-gray-700">
            @foreach($confiables as $d)
                <li>{{ \Illuminate\Support\Str::limit($d->agente ?: 'Navegador sin identificar', 70) }} · último uso {{ $d->ultimo_uso?->format('d/m/Y H:i') }} · hasta {{ $d->vence_en->format('d/m/Y') }}</li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('perfil.dispositivos') }}">@csrf @method('DELETE')
            <button class="btn btn-sec">Volver a pedir el código en todos</button>
        </form>
    </section>
    @endif

    <section class="card">
        <h2 class="mb-3 font-semibold">Cambiar contraseña</h2>
        <form method="POST" action="{{ route('perfil.clave') }}" class="space-y-3">@csrf @method('PUT')
            <div><label class="etiqueta" for="actual">Contraseña actual</label><input id="actual" name="actual" type="password" required class="campo" autocomplete="current-password"></div>
            <div><label class="etiqueta" for="password">Nueva contraseña</label><input id="password" name="password" type="password" required minlength="10" class="campo" autocomplete="new-password"></div>
            <div><label class="etiqueta" for="password_confirmation">Repite la nueva contraseña</label><input id="password_confirmation" name="password_confirmation" type="password" required class="campo" autocomplete="new-password"></div>
            <button class="btn btn-sec w-full">Actualizar contraseña</button>
        </form>
    </section>
</div>
@endsection
