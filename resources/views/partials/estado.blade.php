@php
    $colores = ['borrador' => 'bg-amber-100 text-amber-800', 'pendiente' => 'bg-blue-100 text-blue-800', 'aprobado' => 'bg-green-100 text-green-800',
        'enviado' => 'bg-green-100 text-green-800', 'rechazado' => 'bg-red-100 text-red-800', 'cerrado' => 'bg-gray-200 text-gray-800'];
@endphp
<span class="chip {{ $colores[$r->estado] ?? 'bg-gray-100' }}">{{ \App\Models\Registro::ESTADOS[$r->estado] ?? $r->estado }}</span>
@if($r->resultado === 'no_apto')<span class="chip bg-red-600 text-white">NO APTO</span>@elseif($r->esPreoperacional())<span class="chip bg-green-600 text-white">APTO</span>@endif
