@extends('layouts.invitado')
@section('titulo', 'Cambia tu contraseña')
@section('contenido')
<form method="POST" action="{{ route('seguridad.clave') }}" class="space-y-3 text-sm text-gray-700">
    @csrf @method('PUT')
    <h1 class="text-lg font-bold text-gray-900">Cambia tu contraseña</h1>
    <p>Tu contraseña aparece en filtraciones de datos públicas de otros sitios, así que alguien podría adivinarla. Para proteger la información de la empresa, crea una nueva que no uses en otro lugar.</p>
    <div><label class="etiqueta" for="actual">Contraseña actual</label><input id="actual" name="actual" type="password" required class="campo" autocomplete="current-password"></div>
    <div><label class="etiqueta" for="password">Nueva contraseña (mínimo 10 caracteres, letras y números)</label><input id="password" name="password" type="password" required minlength="10" class="campo" autocomplete="new-password"></div>
    <div><label class="etiqueta" for="password_confirmation">Repite la nueva contraseña</label><input id="password_confirmation" name="password_confirmation" type="password" required class="campo" autocomplete="new-password"></div>
    <button class="btn btn-primario w-full">Guardar contraseña</button>
</form>
@endsection
