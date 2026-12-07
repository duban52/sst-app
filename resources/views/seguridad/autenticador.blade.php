@extends('layouts.invitado')
@section('titulo', 'App autenticadora')
@section('contenido')
<div class="space-y-3 text-sm text-gray-700">
    <h1 class="text-lg font-bold text-gray-900">{{ $user->autenticadorActivo() ? 'Cambiar de celular' : 'Configura tu app autenticadora' }}</h1>
    @if($user->requiereAutenticador() && ! $user->autenticadorActivo())
        <p>Tu rol administra información de toda la empresa, por eso debe ingresar con un código de una app autenticadora además de la contraseña.</p>
    @endif
    <ol class="list-decimal space-y-1 pl-5">
        <li>Instala en tu celular Google Authenticator, Microsoft Authenticator o similar.</li>
        <li>En la app agrega una cuenta y escanea este código. Si estás en el mismo celular, toca <b>Abrir en la app</b> o copia la clave.</li>
        <li>Escribe abajo el código de 6 dígitos que muestra la app.</li>
    </ol>
    <div class="mx-auto w-52 rounded-lg bg-white p-2 ring-1 ring-gray-200 [&>svg]:h-auto [&>svg]:w-full" role="img" aria-label="Código QR para la app autenticadora">{!! $qr !!}</div>
    <a href="{{ $uri }}" class="btn btn-sec w-full">Abrir en la app</a>
    <p class="text-center">Clave: <code class="select-all break-all font-mono text-gray-900">{{ trim(chunk_split($secreto, 4, ' ')) }}</code></p>
    <form method="POST" action="{{ route('seguridad.autenticador') }}" class="space-y-3">
        @csrf
        @if($user->autenticadorActivo())
            <div><label class="etiqueta" for="actual">Contraseña actual</label><input id="actual" name="actual" type="password" required class="campo" autocomplete="current-password"></div>
        @endif
        <div>
            <label class="etiqueta" for="codigo">Código de la app</label>
            <input id="codigo" name="codigo" required autofocus inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" class="campo text-center text-2xl tracking-[0.5em]">
        </div>
        <button class="btn btn-primario w-full">Activar</button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="text-center">@csrf<button class="text-marca-600 underline">Salir</button></form>
</div>
@endsection
