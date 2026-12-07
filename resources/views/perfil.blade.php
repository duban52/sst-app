@extends('layouts.app')
@section('titulo', 'Mi perfil')
@section('contenido')
<div class="mx-auto max-w-xl space-y-4">
    <h1 class="text-xl font-bold">Mi perfil</h1>
    <div class="card text-sm">
        <p class="font-semibold">{{ $user->name }}</p>
        <p class="text-gray-600">{{ $user->email }} · {{ \App\Models\User::ROLES[$user->rol] }}</p>
        @if($yo)<p class="text-gray-600">CC {{ $yo->cedula }} · {{ $yo->cargo }}</p>@endif
    </div>

    @if($yo)
        <section class="card space-y-3">
            <h2 class="font-semibold">Mi firma registrada</h2>
            <p class="text-sm text-gray-600">Dibújala una vez y luego firma tus preoperacionales y permisos con un toque.</p>
            @if($yo->firma_path)
                <img src="{{ route('perfil.firma.ver') }}?{{ crc32($yo->firma_path . $yo->updated_at) }}" alt="Mi firma" class="h-24 rounded-lg bg-gray-50 ring-1 ring-gray-200">
            @endif
            <form method="POST" action="{{ route('perfil.firma') }}" x-data="firma" class="space-y-2">@csrf
                @include('partials.pad')
                <button class="btn btn-primario w-full">{{ $yo->firma_path ? 'Reemplazar firma' : 'Guardar firma' }}</button>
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
