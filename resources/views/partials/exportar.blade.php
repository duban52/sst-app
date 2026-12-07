{{-- Botones de exportación. Recibe $excel y $pdf (URLs). --}}
<div class="flex items-center justify-end gap-2 text-sm">
    <span class="text-gray-500">Exportar:</span>
    <a href="{{ $excel }}" class="rounded-lg bg-green-50 px-3 py-1.5 font-medium text-green-800 ring-1 ring-green-200 hover:bg-green-100">Excel</a>
    <a href="{{ $pdf }}" class="rounded-lg bg-red-50 px-3 py-1.5 font-medium text-red-800 ring-1 ring-red-200 hover:bg-red-100">PDF</a>
</div>
