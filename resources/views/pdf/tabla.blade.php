{{-- Listado genérico a PDF. Variables: $empresa, $titulo, $hojas (nombre => [encabezados, filas]), $codigo? --}}
@extends('pdf.base')
@section('contenido')
@foreach($hojas as $nombre => [$encabezados, $filas])
    @if(count($hojas) > 1)<h2>{{ $nombre }}</h2>@endif
    <table class="datos" style="margin-top:6px">
        <thead><tr>@foreach($encabezados as $e)<th>{{ $e }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse($filas as $f)
                <tr>@foreach(array_values((array) $f) as $v)<td>{{ \App\Support\Exportar::valor($v) }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($encabezados) }}">Sin registros.</td></tr>
            @endforelse
        </tbody>
    </table>
@endforeach
@endsection
