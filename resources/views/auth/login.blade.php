@extends('layouts.invitado')
@section('titulo', 'Ingresar')
@section('contenido')
<form method="POST" action="{{ route('login') }}" class="space-y-4">
    @csrf
    <div>
        <label class="etiqueta" for="email">Correo electrónico</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" inputmode="email" class="campo">
    </div>
    <div x-data="{ ver: false }">
        <label class="etiqueta" for="password">Contraseña</label>
        <div class="relative">
            <input id="password" name="password" :type="ver ? 'text' : 'password'" type="password" required autocomplete="current-password" class="campo pr-16">
            <button type="button" @click="ver = !ver" class="absolute inset-y-0 right-0 px-3 text-sm text-marca-600" x-text="ver ? 'Ocultar' : 'Ver'">Ver</button>
        </div>
    </div>
    <label class="flex items-center gap-2 text-sm text-gray-700">
        <input type="checkbox" name="recordar" value="1" class="h-5 w-5 rounded"> Mantener sesión en este dispositivo
    </label>
    <button class="btn btn-primario w-full">Ingresar</button>
    <p class="text-center text-sm"><a class="text-marca-600 underline" href="{{ route('password.request') }}">¿Olvidaste tu contraseña?</a></p>
</form>
@endsection
