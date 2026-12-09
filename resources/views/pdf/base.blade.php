{{-- Plantilla PDF (dompdf: CSS simple, sin Tailwind). Variables: $empresa, $titulo, $codigo?, $version?, $consecutivo?
     Lleva la identidad de la empresa: logo, color, texto del encabezado y pie de página. --}}
@php $marca = ($empresa ?? new \App\Models\Empresa)->paleta(); @endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 14mm 12mm 18mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #111827; }
    table { border-collapse: collapse; width: 100%; }
    .w-full { width: 100%; }
    .enc td { border: 1px solid #1f2937; text-align: center; padding: 4px; }
    .enc .titulo { font-size: 11px; font-weight: bold; text-transform: uppercase; }
    h2 { font-size: 11px; margin: 10px 0 4px; }
    h3 { font-size: 9px; background: #e5e7eb; padding: 3px 5px; margin: 8px 0 2px; text-transform: uppercase; }
    .datos td, .datos th { border: 1px solid #9ca3af; padding: 3px 4px; vertical-align: top; text-align: left; }
    .datos th { background: #dbeafe; }
    tr.border-b td { border-bottom: 1px solid #e5e7eb; padding: 2px 3px; vertical-align: top; }
    td.w-3\/5 { width: 60%; color: #4b5563; }
    .border, .border td, .border th { border: 1px solid #9ca3af; padding: 2px; }
    .text-red-700 { color: #b91c1c; } .text-amber-700 { color: #b45309; } .font-semibold { font-weight: bold; }
    .text-gray-700, .text-gray-500 { color: #4b5563; } .block { display: block; }
    .bg-gray-50 { background: #f9fafb; }
    .firma { display: inline-block; width: 31%; margin: 0 1% 6px 0; border: 1px solid #d1d5db; padding: 4px; vertical-align: top; }
    .firma img { height: 40px; }
    .nota { font-size: 7px; color: #6b7280; margin-top: 10px; }
    .chip { padding: 1px 4px; border-radius: 3px; background: #f3f4f6; }
    .datos th { background: {{ $marca['50'] }}; }
    h3 { border-left: 3px solid {{ $marca['600'] }}; }
    .enc { border-top: 3px solid {{ $marca['600'] }}; }
    .logo { max-height: 42px; max-width: 150px; margin-bottom: 2px; }
    .pie { position: fixed; bottom: -10mm; left: 0; right: 110px; font-size: 7px; color: #6b7280; }
</style>
</head>
<body>
@if($empresa?->ajuste('pie'))<div class="pie">{{ $empresa->ajuste('pie') }}</div>@endif
<table class="enc">
    <tr>
        <td rowspan="3" style="width:24%">
            @if($logo = $empresa?->logoDataUri())<img src="{{ $logo }}" class="logo" alt=""><br>@endif
            <b>{{ $empresa?->nombre }}</b><br>NIT {{ $empresa?->nit }}
        </td>
        <td>{{ $empresa?->ajuste('encabezado') ?? \App\Models\Empresa::AJUSTES['encabezado'] }}</td>
        <td style="width:24%">Código: {{ $codigo ?? '—' }}</td>
    </tr>
    <tr>
        <td rowspan="2" class="titulo">{{ $titulo }}</td>
        <td>Versión: {{ $version ?? '1' }}</td>
    </tr>
    <tr><td>{{ $consecutivo ?? 'Generado: '.now()->format('d/m/Y g:i a') }}</td></tr>
</table>
@yield('contenido')
</body>
</html>
