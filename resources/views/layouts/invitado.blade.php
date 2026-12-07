<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1d4ed8">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/icono.svg" type="image/svg+xml">
    <title>@yield('titulo') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-invitado class="flex min-h-screen items-center justify-center bg-gradient-to-b from-marca-600 to-marca-700 p-4 antialiased">
<main class="w-full max-w-sm">
    <div class="mb-6 flex flex-col items-center text-white">
        <img src="/icono.svg" alt="" class="mb-3 h-14 w-14 rounded-2xl bg-white p-1.5 shadow">
        <h1 class="text-xl font-bold">{{ config('app.name') }}</h1>
        <p class="text-sm text-blue-100">Sistema de gestión de seguridad y salud en el trabajo</p>
    </div>
    <div class="card space-y-4 p-6">
        @if(session('ok'))<div class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800" role="status">{{ session('ok') }}</div>@endif
        @if($errors->any())<div class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $errors->first() }}</div>@endif
        @yield('contenido')
    </div>
</main>
</body>
</html>
