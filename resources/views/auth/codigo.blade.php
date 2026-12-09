@extends('layouts.invitado')
@section('titulo', 'Código de acceso')
@section('contenido')
<form method="POST" action="{{ route('2fa') }}" class="space-y-4">
    @csrf
    @if($modo === 'app')
        <p class="text-sm text-gray-700">Escribe el código de 6 dígitos que muestra tu app autenticadora (Google Authenticator, Microsoft Authenticator o similar).</p>
    @else
        <p class="text-sm text-gray-700">Enviamos un código de 6 dígitos a <b>{{ $email }}</b>. Vence en 10 minutos.</p>
    @endif
    <div>
        <label class="etiqueta" for="codigo">Código</label>
        <input id="codigo" name="codigo" required autofocus inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" class="campo text-center text-2xl tracking-[0.5em]">
        @error('codigo')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
    </div>
    <label class="flex items-center gap-2 text-sm text-gray-700">
        <input type="checkbox" name="confiar" value="1" class="h-5 w-5 rounded"> Confiar en este dispositivo por {{ $dias }} días
    </label>
    <p class="-mt-2 text-xs text-gray-500">No lo marques en un equipo compartido o público.</p>
    <button class="btn btn-primario w-full">Verificar</button>
</form>
<form method="POST" action="{{ route('2fa.reenviar') }}" class="mt-3 text-center">@csrf
    <button class="text-sm text-marca-600 underline">{{ $modo === 'app' ? '¿No tienes el celular? Enviar un código a mi correo' : 'Enviar otro código' }}</button>
</form>
@endsection
