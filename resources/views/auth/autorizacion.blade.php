@extends('layouts.invitado')
@section('titulo', 'Autorización de datos')
@section('contenido')
<form method="POST" action="{{ route('autorizacion') }}" class="space-y-4 text-sm text-gray-700">
    @csrf
    <h1 class="text-lg font-bold text-gray-900">Autorización para el tratamiento de datos personales</h1>
    <p>Como lo exige la Ley 1581 de 2012, antes de usar la aplicación autorizas a <strong>{{ $empresa }}</strong>, responsable del tratamiento,
        a recoger y usar tus datos personales para administrar el Sistema de Gestión de Seguridad y Salud en el Trabajo:
        afiliaciones, licencias y certificados, formatos y firmas, capacitaciones, reportes de incidentes y alertas de vencimientos.</p>
    <p>Algunos datos son <strong>sensibles</strong> (aptitud médica, restricciones, incapacidades, encuestas de salud). No estás obligado a entregarlos
        salvo que la ley lo exija; se guardan cifrados y solo los ven las personas autorizadas de SST y gestión humana.
        La historia clínica no se guarda en la aplicación.</p>
    <p>Puedes conocer, actualizar, rectificar y pedir la supresión de tus datos, o revocar esta autorización, escribiendo al responsable del SG-SST de tu empresa.
        Tus firmas y la fecha, hora e IP en que aceptas quedan registradas como evidencia (Ley 527 de 1999).</p>
    <label class="flex items-start gap-2">
        <input type="checkbox" name="acepto" value="1" class="mt-0.5 h-5 w-5 shrink-0 rounded" required>
        <span>He leído y autorizo el tratamiento de mis datos personales, incluidos los sensibles, para estas finalidades.</span>
    </label>
    @error('acepto')<p class="text-red-700">{{ $message }}</p>@enderror
    <button class="btn btn-primario w-full">Aceptar y continuar</button>
</form>
<form method="POST" action="{{ route('logout') }}" class="mt-3 text-center">@csrf<button class="text-sm text-gray-500 underline">No acepto, salir</button></form>
@endsection
