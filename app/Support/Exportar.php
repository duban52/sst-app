<?php

namespace App\Support;

use Dompdf\Dompdf;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/** Exportación de cualquier documento o listado a Excel (.xlsx) y PDF. */
class Exportar
{
    /**
     * @param  array<string, array{0: array, 1: iterable}>  $hojas  nombre de hoja => [encabezados, filas]
     */
    public static function excel(string $archivo, array $hojas)
    {
        return response()->streamDownload(function () use ($hojas) {
            $w = new Writer;
            $w->openToFile('php://output');
            // Encabezados con un tono suave del color de la empresa (azul claro si no tiene marca propia).
            $empresa = \App\Models\Registro::empresaActual();
            $fondo = $empresa?->tieneMarca() ? ltrim(\App\Models\Empresa::mezclar($empresa->paleta()['600'], '#ffffff', 0.82), '#') : 'DBEAFE';
            $titulo = (new Style)->withFontBold(true)->withBackgroundColor(strtoupper($fondo))->withShouldWrapText(true);
            $celda = (new Style)->withShouldWrapText(true);
            $primera = true;
            foreach ($hojas as $nombre => [$encabezados, $filas]) {
                $hoja = $primera ? $w->getCurrentSheet() : $w->addNewSheetAndMakeItCurrent();
                $primera = false;
                $hoja->setName(Str::limit(str_replace([chr(92), '/', '?', '*', '[', ']', ':'], ' ', $nombre), 31, ''));
                $hoja->setColumnWidthForRange(24, 1, max(1, count($encabezados)));
                $w->addRow(Row::fromValuesWithStyle($encabezados, $titulo));
                foreach ($filas as $f) {
                    $w->addRow(Row::fromValuesWithStyle(array_map([self::class, 'valor'], array_values((array) $f)), $celda));
                }
            }
            $w->close();
        }, self::nombre($archivo).'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Un listado (una o varias hojas) a Excel o a PDF, con el mismo contenido. */
    public static function listado(string $formato, string $titulo, array $hojas, ?string $codigo = null)
    {
        abort_unless(in_array($formato, ['excel', 'pdf'], true), 404);
        if ($formato === 'excel') {
            return self::excel($titulo, $hojas);
        }
        $columnas = max(array_map(fn ($h) => count($h[0]), $hojas) ?: [1]);

        return self::pdf('pdf.tabla', ['empresa' => \App\Models\Registro::empresaActual(), 'titulo' => $titulo, 'codigo' => $codigo, 'hojas' => $hojas],
            $titulo, $columnas > 6 ? 'landscape' : 'portrait');
    }

    /** Renderiza una vista Blade (con CSS propio, sin Tailwind) a PDF tamaño carta. */
    public static function pdf(string $vista, array $datos, string $archivo, string $orientacion = 'portrait')
    {
        $pdf = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'chroot' => [public_path()]]);
        $pdf->loadHtml(view($vista, $datos)->render(), 'UTF-8');
        $pdf->setPaper('letter', $orientacion);
        $pdf->render();
        $c = $pdf->getCanvas();
        $c->page_text($c->get_width() - 100, $c->get_height() - 24, 'Página {PAGE_NUM} de {PAGE_COUNT}', null, 7, [0.4, 0.4, 0.4]);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.self::nombre($archivo).'.pdf"',
        ]);
    }

    public static function valor($v): string|int|float
    {
        return match (true) {
            $v === null => '',
            is_bool($v) => $v ? 'Sí' : 'No',
            $v instanceof \DateTimeInterface => $v->format($v->format('H:i:s') === '00:00:00' ? 'd/m/Y' : 'd/m/Y H:i'),
            is_array($v) => implode(', ', array_map(fn ($x) => is_array($x) ? implode(' / ', $x) : $x, $v)),
            is_int($v), is_float($v) => $v,
            default => (string) $v,
        };
    }

    private static function nombre(string $archivo): string
    {
        return Str::slug($archivo).'-'.now()->format('Ymd');
    }
}
