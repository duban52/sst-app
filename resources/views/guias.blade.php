@extends('layouts.app')
@section('titulo', 'Guías rápidas')
@section('contenido')
<div class="mx-auto max-w-2xl space-y-4">
    <h1 class="text-xl font-bold">Guías rápidas</h1>

    <section class="card space-y-3">
        <h2 class="font-semibold">Código de colores de seguridad (NTC 1461)</h2>
        <ul class="space-y-2 text-sm">
            @foreach([['bg-red-600', 'Rojo', 'Prohibición, pare y equipos contra incendio (extintores, gabinetes, alarmas).'],
                ['bg-yellow-400', 'Amarillo', 'Advertencia y precaución: riesgo eléctrico, caídas, obstáculos, materiales peligrosos.'],
                ['bg-blue-600', 'Azul', 'Obligación: uso de casco, gafas, guantes, arnés u otro elemento de protección.'],
                ['bg-green-600', 'Verde', 'Condición segura: salidas y rutas de evacuación, punto de encuentro, primeros auxilios.']] as [$c, $n, $t])
                <li class="flex items-start gap-3"><span class="mt-0.5 h-6 w-6 shrink-0 rounded {{ $c }}" aria-hidden="true"></span><p><b>{{ $n }}:</b> {{ $t }}</p></li>
            @endforeach
        </ul>
        <p class="text-xs text-gray-500">Las señales de prohibición son círculos con banda roja; las de advertencia, triángulos amarillos; las de obligación, círculos azules; las de salvamento, rectángulos verdes.</p>
    </section>

    <section class="card space-y-2 text-sm">
        <h2 class="font-semibold">Qué hacer en una emergencia</h2>
        <ol class="list-decimal space-y-1 pl-5">
            <li>Conserva la calma y da la alarma. Si hay un lesionado, no lo muevas salvo que corra más peligro.</li>
            <li>Sigue las instrucciones de la brigada y sal por la ruta de evacuación señalizada en verde. No uses ascensores ni te devuelvas por tus cosas.</li>
            <li>Ve al punto de encuentro y repórtate con el coordinador de tu área.</li>
            <li>Llama a la línea de emergencias <a href="tel:123" class="font-semibold text-marca-600 underline">123</a> y a la línea de atención de la ARL.</li>
            <li>Cuando todo esté controlado, reporta el evento en la app.</li>
        </ol>
        <a href="{{ route('eventos.create') }}" class="btn btn-peligro w-full">Reportar un evento</a>
    </section>

    <section class="card space-y-2 text-sm">
        <h2 class="font-semibold">Convivencia laboral, acoso laboral y acoso sexual</h2>
        <p><b>Acoso laboral</b> (Ley 1010 de 2006): preséntalo al comité de convivencia laboral (Res. 3461 de 2025). Solo lo ven los miembros del comité y se trata con reserva.</p>
        <ol class="list-decimal space-y-1 pl-5">
            <li>Presenta la queja por escrito en la app.</li>
            <li>El comité escucha a las partes y busca un acuerdo con un plan de mejora.</li>
            <li>Si no hay acuerdo o la conducta sigue, el caso pasa a la alta dirección y puedes acudir al inspector del trabajo.</li>
        </ol>
        <p><b>Acoso sexual</b> (Ley 2365 de 2024): no lo tramita el comité de convivencia. Repórtalo a gestión humana o a la gerencia por cualquier medio; también puedes denunciarlo ante la Fiscalía.</p>
        <p class="text-xs text-gray-500">Nadie puede tomar represalias contra quien presenta una queja de buena fe.</p>
        <a href="{{ route('quejas.create') }}" class="btn btn-sec w-full">Presentar una queja</a>
    </section>
</div>
@endsection
