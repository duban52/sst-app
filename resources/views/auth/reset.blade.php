@extends('layouts.invitado')
@section('titulo', 'Nueva contraseña')
@section('contenido')
<form method="POST" action="{{ route('password.update') }}" class="space-y-4">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div>
        <label class="etiqueta" for="email">Correo electrónico</label>
        <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required class="campo" autocomplete="username">
    </div>
    <div>
        <label class="etiqueta" for="password">Nueva contraseña</label>
        <input id="password" name="password" type="password" required minlength="10" autocomplete="new-password" class="campo">
        <p class="mt-1 text-xs text-gray-500">Mínimo 10 caracteres, con letras y números.</p>
    </div>
    <div>
        <label class="etiqueta" for="password_confirmation">Repite la contraseña</label>
        <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="campo">
    </div>
    <button class="btn btn-primario w-full">Guardar contraseña</button>
</form>
@endsection
