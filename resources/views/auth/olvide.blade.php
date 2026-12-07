@extends('layouts.invitado')
@section('titulo', 'Recuperar contraseña')
@section('contenido')
<form method="POST" action="{{ route('password.email') }}" class="space-y-4">
    @csrf
    <p class="text-sm text-gray-600">Escribe tu correo y te enviaremos un enlace para crear una nueva contraseña.</p>
    <div>
        <label class="etiqueta" for="email">Correo electrónico</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus inputmode="email" class="campo">
    </div>
    <button class="btn btn-primario w-full">Enviar enlace</button>
    <p class="text-center text-sm"><a class="text-marca-600 underline" href="{{ route('login') }}">Volver a ingresar</a></p>
</form>
@endsection
