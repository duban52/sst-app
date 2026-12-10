<?php

namespace App\Support;

use App\Models\Empresa;
use App\Models\Registro;
use App\Models\Vehiculo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Un registro (ATS, permiso, preoperacional, inspección...) en Excel con la misma presentación del PDF:
 * encabezado con logo y código, datos generales, secciones, listas de chequeo en cuadrícula, firmas con su
 * imagen y nota legal. Queda listo para imprimir en carta vertical, ajustado a una página de ancho.
 */
class ExcelRegistro
{
    /** 12 columnas iguales: permiten repartir 2, 3, 4 o 6 bloques y cuadrar la hoja en el ancho de una carta. */
    private const COLUMNAS = 12;

    private const ANCHO = 8.6;

    private const GRIS = 'E5E7EB';

    private const BORDE = '9CA3AF';

    private Worksheet $hoja;

    private int $fila = 1;

    private array $marca;

    public function __construct(private Registro $r, private $nombres)
    {
        $this->marca = array_map(fn ($c) => strtoupper(ltrim($c, '#')), ($r->empresa ?? new Empresa)->paleta());
    }

    public static function descargar(Registro $r, $nombres, string $archivo)
    {
        $libro = (new self($r, $nombres))->libro();

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
            $libro->disconnectWorksheets();
        }, Str::slug($archivo).'-'.now()->format('Ymd').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function libro(): Spreadsheet
    {
        $libro = new Spreadsheet;
        $libro->getProperties()->setCreator($this->r->empresa?->nombre ?? 'SST')->setTitle($this->r->titulo().' No. '.$this->r->id);
        $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
        $libro->getDefaultStyle()->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        $this->hoja = $libro->getActiveSheet();
        $this->hoja->setTitle(Str::limit(str_replace([chr(92), '/', '?', '*', '[', ']', ':'], ' ', $this->r->definicion['codigo'] ?? 'Registro').' No '.$this->r->id, 31, ''));
        $this->hoja->setShowGridlines(false);
        for ($c = 1; $c <= self::COLUMNAS; $c++) {
            $this->hoja->getColumnDimensionByColumn($c)->setWidth(self::ANCHO);
        }

        $this->encabezado();
        $this->datosGenerales();
        $this->novedades();
        foreach ($this->r->definicion['secciones'] ?? [] as $i => $sec) {
            $this->seccion($i, $sec);
        }
        $this->firmas();
        $this->cierre();
        $this->impresion();

        return $libro;
    }

    // ------------------------------------------------------------------ bloques

    private function encabezado(): void
    {
        $e = $this->r->empresa;
        $f = $this->fila;
        // Logo y razón social (A:C), texto del sistema y título (D:I), código, versión y consecutivo (J:L).
        $this->unir($f, 1, $f + 2, 3);
        $this->unir($f, 4, $f, 9);
        $this->unir($f + 1, 4, $f + 2, 9);
        foreach ([0, 1, 2] as $k) {
            $this->unir($f + $k, 10, $f + $k, 12);
        }
        $logo = $this->imagen($e?->logo_path, 'Logo');
        $this->poner($f, 1, trim(($e?->nombre ?? '')."\nNIT ".($e?->nit ?? '')));
        $this->poner($f, 4, $e?->ajuste('encabezado') ?? Empresa::AJUSTES['encabezado']);
        $this->poner($f + 1, 4, Str::upper($this->r->titulo()));
        $this->poner($f, 10, 'Código: '.($this->r->definicion['codigo'] ?? '—'));
        $this->poner($f + 1, 10, 'Versión: '.($this->r->plantilla_version ?? '1'));
        $this->poner($f + 2, 10, 'Registro No. '.$this->r->id);

        $todo = $this->rango($f, 1, $f + 2, 12);
        $this->hoja->getStyle($todo)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $this->hoja->getStyle($todo)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('1F2937');
        $this->hoja->getStyle($this->rango($f, 1, $f, 12))->getBorders()->getTop()->setBorderStyle(Border::BORDER_THICK)->getColor()->setRGB($this->marca['600']);
        $this->hoja->getStyle($this->rango($f, 1, $f, 1))->getFont()->setBold(true);
        $this->hoja->getStyle($this->rango($f + 1, 4, $f + 1, 4))->getFont()->setBold(true)->setSize(12);
        $this->hoja->getStyle($this->rango($f, 4, $f, 4))->getFont()->setSize(8);
        $this->hoja->getRowDimension($f)->setRowHeight(24);
        $this->hoja->getRowDimension($f + 1)->setRowHeight(22);
        $this->hoja->getRowDimension($f + 2)->setRowHeight(22);
        if ($logo) {
            $logo->setCoordinates('A'.$f)->setOffsetX(6)->setOffsetY(4);
            $this->encajar($logo, 3 * self::ANCHO * 7 - 12, 34);
            $logo->setWorksheet($this->hoja);
            $this->hoja->getStyle($this->rango($f, 1, $f, 1))->getAlignment()->setVertical(Alignment::VERTICAL_BOTTOM);
            $this->hoja->getRowDimension($f)->setRowHeight(30);
            $this->hoja->getRowDimension($f + 1)->setRowHeight(24);
            $this->hoja->getRowDimension($f + 2)->setRowHeight(24);
        }
        $this->fila = $f + 4;
    }

    private function datosGenerales(): void
    {
        $r = $this->r;
        $pares = [
            ['Diligenciado', ($r->diligenciado_at ?? $r->created_at)?->format('d/m/Y g:i a').' por '.$r->user?->name],
            ['Estado', Registro::ESTADOS[$r->estado] ?? $r->estado],
        ];
        if ($r->resultado) {
            $pares[] = ['Resultado', $r->resultado === 'no_apto' ? 'NO APTO' : 'APTO'];
        }
        if ($v = $r->vehiculo) {
            $pares[] = ['Vehículo', trim($v->placa.' · '.(Vehiculo::TIPOS[$v->tipo] ?? $v->tipo).' '.$v->marca)];
            $pares[] = ['Kilometraje', number_format((int) $r->valor('kilometraje'), 0, ',', '.').' km'];
            $pares[] = ['SOAT vence', $v->soat_vence?->format('d/m/Y') ?? '—'];
            $pares[] = ['Técnico-mecánica vence', $v->tecnomecanica_vence?->format('d/m/Y') ?? '—'];
        }
        $this->titulo('Datos generales');
        // Dos datos por fila: etiqueta (2 col) + valor (4 col), a cada lado.
        foreach (array_chunk($pares, 2) as $fila) {
            foreach ($fila as $k => [$etq, $val]) {
                $c = $k * 6 + 1;
                $this->unir($this->fila, $c, $this->fila, $c + 1);
                $this->unir($this->fila, $c + 2, $this->fila, $c + 5);
                $this->poner($this->fila, $c, $etq);
                $this->poner($this->fila, $c + 2, $val);
                $this->hoja->getStyle($this->rango($this->fila, $c, $this->fila, $c))->getFont()->setBold(true);
                $this->hoja->getStyle($this->rango($this->fila, $c, $this->fila, $c + 1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($this->marca['50']);
                if ($val === 'NO APTO') {
                    $this->hoja->getStyle($this->rango($this->fila, $c + 2, $this->fila, $c + 2))->getFont()->setBold(true)->getColor()->setRGB('B91C1C');
                }
            }
            $this->bordes($this->fila, 1, $this->fila, count($fila) * 6);
            $this->alto($this->fila, [[$fila[0][0], 2], [$fila[0][1], 4], [$fila[1][0] ?? '', 2], [$fila[1][1] ?? '', 4]]);
            $this->fila++;
        }
        $this->fila++;
    }

    private function novedades(): void
    {
        if (! $this->r->alertas) {
            return;
        }
        $this->titulo('Novedades');
        foreach ($this->r->alertas as $a) {
            $txt = $a['label'].': '.$a['valor'].(! empty($a['obs']) ? ' — '.$a['obs'] : '');
            $this->unir($this->fila, 1, $this->fila, 12);
            $this->poner($this->fila, 1, $txt);
            $this->hoja->getStyle($this->rango($this->fila, 1, $this->fila, 1))->getFont()->setBold(true)->getColor()->setRGB(! empty($a['critico']) ? 'B91C1C' : 'B45309');
            $this->alto($this->fila, [[$txt, 12]]);
            $this->fila++;
        }
        $this->fila++;
    }

    private function seccion(int $i, array $sec): void
    {
        $campos = collect(Formato::campos($this->r->definicion))->where('seccion', $i)
            ->reject(fn ($c) => ! empty($c['calculado']) && $this->valor($c) === null)->values();
        if ($campos->isEmpty()) {
            return;
        }
        $this->titulo($sec['titulo'] ?? '');
        // Las preguntas de chequeo seguidas con las mismas opciones van en cuadrícula (una columna por opción, como el formato en papel).
        $grupo = [];
        $cerrar = function () use (&$grupo) {
            if ($grupo) {
                $this->cuadricula($grupo);
                $grupo = [];
            }
        };
        foreach ($campos as $c) {
            $ops = $c['opciones'] ?? [];
            $cuadra = $c['tipo'] === 'check' && count($ops) >= 2 && count($ops) <= 4;
            if ($cuadra && $grupo && ($grupo[0]['opciones'] ?? []) !== $ops) {
                $cerrar();
            }
            if ($cuadra) {
                $grupo[] = $c;

                continue;
            }
            $cerrar();
            $c['tipo'] === 'pasos' ? $this->pasos($c) : $this->pregunta($c);
        }
        $cerrar();
        $this->fila++;
    }

    /** Pregunta y respuesta: 7 columnas para la pregunta y 5 para la respuesta (60 / 40 como el PDF). */
    private function pregunta(array $c): void
    {
        $txt = $this->texto($c);
        $obs = $this->r->respuestas[$c['id'].'__obs'] ?? null;
        $this->unir($this->fila, 1, $this->fila, 7);
        $this->unir($this->fila, 8, $this->fila, 12);
        $this->poner($this->fila, 1, $c['label']);
        $this->poner($this->fila, 8, $txt.($obs ? "\nObs.: ".$obs : ''));
        $this->hoja->getStyle($this->rango($this->fila, 1, $this->fila, 1))->getFont()->getColor()->setRGB('4B5563');
        $this->colorear($c, $this->rango($this->fila, 8, $this->fila, 8));
        $this->hoja->getStyle($this->rango($this->fila, 1, $this->fila, 12))->getBorders()->getBottom()->setBorderStyle(Border::BORDER_HAIR)->getColor()->setRGB(self::BORDE);
        $this->alto($this->fila, [[$c['label'], 7], [$txt.($obs ? "\nObs.: ".$obs : ''), 5]]);
        $this->fila++;
    }

    /** Lista de chequeo: ítem a la izquierda y una columna por opción marcada con X. La observación va debajo. */
    private function cuadricula(array $grupo): void
    {
        $ops = $grupo[0]['opciones'];
        $n = count($ops);
        $fin = self::COLUMNAS - $n;
        $f = $this->fila;
        $this->unir($f, 1, $f, $fin);
        $this->poner($f, 1, 'Ítem');
        foreach ($ops as $k => $op) {
            $this->poner($f, $fin + 1 + $k, $op);
        }
        $enc = $this->rango($f, 1, $f, 12);
        $this->hoja->getStyle($enc)->getFont()->setBold(true)->setSize(8);
        $this->hoja->getStyle($enc)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($this->marca['50']);
        $this->hoja->getStyle($this->rango($f, $fin + 1, $f, 12))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $this->alto($f, array_map(fn ($o) => [$o, 1], $ops));
        $this->bordes($f, 1, $f, 12);
        $this->fila++;

        foreach ($grupo as $c) {
            $v = $this->valor($c);
            $this->unir($this->fila, 1, $this->fila, $fin);
            $this->poner($this->fila, 1, $c['label']);
            $k = array_search($v, $ops, true);
            if ($k !== false) {
                $col = $fin + 1 + $k;
                $this->poner($this->fila, $col, 'X');
                $this->colorear($c, $this->rango($this->fila, $col, $this->fila, $col), true);
            }
            $this->hoja->getStyle($this->rango($this->fila, $fin + 1, $this->fila, 12))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $this->hoja->getStyle($this->rango($this->fila, $fin + 1, $this->fila, 12))->getFont()->setBold(true);
            $this->bordes($this->fila, 1, $this->fila, 12);
            $this->alto($this->fila, [[$c['label'], $fin]]);
            $this->fila++;
            if ($obs = $this->r->respuestas[$c['id'].'__obs'] ?? null) {
                $this->unir($this->fila, 1, $this->fila, 12);
                $this->poner($this->fila, 1, 'Obs.: '.$obs);
                $this->hoja->getStyle($this->rango($this->fila, 1, $this->fila, 1))->getFont()->setItalic(true)->getColor()->setRGB('374151');
                $this->bordes($this->fila, 1, $this->fila, 12);
                $this->alto($this->fila, [['Obs.: '.$obs, 12]]);
                $this->fila++;
            }
        }
    }

    /** Paso a paso del ATS: No. | Paso | Peligros | Controles. */
    private function pasos(array $c): void
    {
        $this->unir($this->fila, 1, $this->fila, 12);
        $this->poner($this->fila, 1, $c['label']);
        $this->hoja->getStyle($this->rango($this->fila, 1, $this->fila, 1))->getFont()->getColor()->setRGB('4B5563');
        $this->fila++;
        $cols = [[1, 1, 'No.'], [2, 5, 'Paso a paso'], [6, 8, 'Peligros'], [9, 12, 'Controles']];
        $fila = function (array $valores, bool $titulo = false) use ($cols) {
            $partes = [];
            foreach ($cols as $k => [$a, $b]) {
                $this->unir($this->fila, $a, $this->fila, $b);
                $this->poner($this->fila, $a, $valores[$k]);
                $partes[] = [(string) $valores[$k], $b - $a + 1];
            }
            $rango = $this->rango($this->fila, 1, $this->fila, 12);
            if ($titulo) {
                $this->hoja->getStyle($rango)->getFont()->setBold(true);
                $this->hoja->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($this->marca['50']);
            }
            $this->hoja->getStyle($this->rango($this->fila, 1, $this->fila, 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $this->bordes($this->fila, 1, $this->fila, 12);
            $this->alto($this->fila, $partes);
            $this->fila++;
        };
        $fila(array_column($cols, 2), true);
        foreach ((array) $this->valor($c) as $n => $p) {
            $fila([$n + 1, $p['paso'] ?? '', $p['peligros'] ?? '', $p['controles'] ?? '']);
        }
    }

    /** Firmas en recuadros de 4 columnas, tres por fila, con la imagen de la firma sobre la línea. */
    private function firmas(): void
    {
        if ($this->r->firmas->isEmpty()) {
            return;
        }
        $this->titulo('Firmas');
        foreach ($this->r->firmas->chunk(3) as $tres) {
            $f = $this->fila;
            foreach ($tres->values() as $k => $firma) {
                $c = $k * 4 + 1;
                $this->unir($f, $c, $f, $c + 3);
                $this->unir($f + 1, $c, $f + 1, $c + 3);
                $img = $firma->firmado_at ? $this->imagen($firma->imagen_path, 'Firma '.$firma->nombre) : null;
                if ($img) {
                    $img->setCoordinates(Coordinate::stringFromColumnIndex($c).$f)->setOffsetX(6)->setOffsetY(3);
                    $this->encajar($img, 4 * self::ANCHO * 7 - 14, 40);
                    $img->setWorksheet($this->hoja);
                } else {
                    $this->poner($f, $c, 'Sin firma');
                    $this->hoja->getStyle($this->rango($f, $c, $f, $c))->getFont()->getColor()->setRGB(self::BORDE);
                    $this->hoja->getStyle($this->rango($f, $c, $f, $c))->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setHorizontal(Alignment::HORIZONTAL_CENTER);
                }
                $pie = new RichText;
                $pie->createTextRun((string) $firma->nombre)->getFont()->setBold(true)->setSize(8)->setName('Arial');
                $pie->createTextRun("\nCC ".$firma->cedula."\n".$firma->rol.($firma->firmado_at ? "\n".$firma->firmado_at->format('d/m/Y g:i a') : ''))->getFont()->setSize(8)->setName('Arial');
                $this->hoja->getCell(Coordinate::stringFromColumnIndex($c).($f + 1))->setValue($pie);
                $this->hoja->getStyle($this->rango($f + 1, $c, $f + 1, $c))->getAlignment()->setIndent(1);
                $this->hoja->getStyle($this->rango($f + 1, $c, $f + 1, $c + 3))->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('111827');
                $this->hoja->getStyle($this->rango($f, $c, $f + 1, $c + 3))->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D1D5DB');
            }
            $this->hoja->getRowDimension($f)->setRowHeight(36);
            $this->alto($f + 1, $tres->map(fn ($x) => [$x->nombre."\nCC\n".$x->rol."\nfecha", 4])->all(), 8);
            // La fila de la imagen y la de los datos no se separan al cambiar de página.
            $this->fila = $f + 3;
        }
    }

    private function cierre(): void
    {
        $r = $this->r;
        if ($r->aprobador) {
            $txt = ($r->estado === 'rechazado' ? 'Rechazado' : 'Aprobado').' por: '.$r->aprobador->name.' el '.$r->aprobado_at?->format('d/m/Y g:i a')
                .($r->cerrado_at ? ' · Cerrado: '.$r->cerrado_at->format('d/m/Y g:i a') : '');
            $this->unir($this->fila, 1, $this->fila, 12);
            $this->poner($this->fila, 1, $txt);
            $this->hoja->getStyle($this->rango($this->fila, 1, $this->fila, 1))->getFont()->setBold(true);
            $this->alto($this->fila, [[$txt, 12]]);
            $this->fila += 2;
        }
        $nota = 'Documento firmado electrónicamente (Ley 527 de 1999, Decreto 2364 de 2012). Cada firma guarda fecha, hora, IP, dispositivo y la huella SHA-256 del contenido firmado. Huella: '.$r->hashContenido().'.';
        if ($r->firmas->whereNotNull('hash')->contains(fn ($f) => $f->hash !== $r->hashContenido())) {
            $nota .= ' ADVERTENCIA: el contenido cambió después de alguna firma.';
        }
        $this->unir($this->fila, 1, $this->fila, 12);
        $this->poner($this->fila, 1, $nota);
        $this->hoja->getStyle($this->rango($this->fila, 1, $this->fila, 1))->getFont()->setSize(7)->getColor()->setRGB('6B7280');
        $this->alto($this->fila, [[$nota, 12]], 7);
    }

    /** Carta vertical, una página de ancho, márgenes como el PDF, encabezado en las páginas siguientes y "Página X de Y". */
    private function impresion(): void
    {
        $ps = $this->hoja->getPageSetup();
        $ps->setPaperSize(PageSetup::PAPERSIZE_LETTER)->setOrientation(PageSetup::ORIENTATION_PORTRAIT)
            ->setFitToWidth(1)->setFitToHeight(0)->setHorizontalCentered(true);
        $ps->setPrintArea('A1:'.Coordinate::stringFromColumnIndex(self::COLUMNAS).$this->fila);
        $m = $this->hoja->getPageMargins();
        $m->setTop(0.6)->setBottom(0.7)->setLeft(0.45)->setRight(0.45)->setHeader(0.25)->setFooter(0.3);

        $e = $this->r->empresa;
        $esc = fn ($t) => str_replace('&', '&&', (string) $t);
        $hf = $this->hoja->getHeaderFooter();
        $hf->setDifferentFirst(true);
        $pie = '&L&7&K6B7280'.$esc($e?->ajuste('pie') ?? '').'&R&7&K6B7280Página &P de &N';
        $hf->setFirstFooter($pie);
        $hf->setOddFooter($pie);
        $hf->setOddHeader('&L&8'.$esc($e?->nombre ?? '').'&C&8&B'.$esc($this->r->titulo()).'&R&8'.$esc(($this->r->definicion['codigo'] ?? '').' · Registro No. '.$this->r->id));
        $this->hoja->setSelectedCell('A1');
    }

    // ------------------------------------------------------------------ utilidades

    private function titulo(string $txt): void
    {
        $this->unir($this->fila, 1, $this->fila, 12);
        $this->poner($this->fila, 1, Str::upper($txt));
        $st = $this->hoja->getStyle($this->rango($this->fila, 1, $this->fila, 12));
        $st->getFont()->setBold(true)->getColor()->setRGB('374151');
        $st->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::GRIS);
        $st->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setIndent(1);
        $st->getBorders()->getLeft()->setBorderStyle(Border::BORDER_THICK)->getColor()->setRGB($this->marca['600']);
        $this->hoja->getRowDimension($this->fila)->setRowHeight(16);
        $this->fila++;
    }

    private function valor(array $c)
    {
        return $this->r->respuestas[$c['id']] ?? null;
    }

    /** Igual que en la pantalla y el PDF: fechas d/m/Y, nombres de trabajadores, "—" si está vacío. */
    private function texto(array $c): string
    {
        $v = $this->valor($c);
        if ($v === null || $v === '' || $v === []) {
            return '—';
        }

        return match ($c['tipo']) {
            'trabajadores' => collect($v)->map(fn ($id) => $this->nombres[$id] ?? "#$id")->implode(', '),
            'persona' => $this->nombres[$v] ?? "#$v",
            'multi' => implode(', ', (array) $v),
            'date' => rescue(fn () => Carbon::parse($v)->format('d/m/Y'), (string) $v, false),
            'actividad' => $this->r->respuestas[$c['id'].'__txt'] ?? "#$v",
            'archivo' => collect($v)->pluck('nombre')->implode(', '),
            default => is_array($v) ? implode(', ', $v) : (string) $v,
        };
    }

    private function colorear(array $c, string $celda, bool $fondo = false): void
    {
        $v = $this->valor($c);
        $color = in_array($v, $c['fallas'] ?? [], true) ? 'B91C1C' : (in_array($v, $c['alertas'] ?? [], true) ? 'B45309' : null);
        if (! $color) {
            return;
        }
        $this->hoja->getStyle($celda)->getFont()->setBold(true)->getColor()->setRGB($color);
        if ($fondo) {
            $this->hoja->getStyle($celda)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color === 'B91C1C' ? 'FEE2E2' : 'FEF3C7');
        }
    }

    private function poner(int $f, int $c, $v): void
    {
        // Todo como texto: evita que Excel convierta cédulas, placas o "1/2" en números o fechas.
        $this->hoja->setCellValueExplicit(Coordinate::stringFromColumnIndex($c).$f, (string) $v, DataType::TYPE_STRING);
    }

    private function unir(int $f1, int $c1, int $f2, int $c2): void
    {
        if ($f1 !== $f2 || $c1 !== $c2) {
            $this->hoja->mergeCells($this->rango($f1, $c1, $f2, $c2));
        }
    }

    private function rango(int $f1, int $c1, int $f2, int $c2): string
    {
        return Coordinate::stringFromColumnIndex($c1).$f1.':'.Coordinate::stringFromColumnIndex($c2).$f2;
    }

    private function bordes(int $f1, int $c1, int $f2, int $c2): void
    {
        $this->hoja->getStyle($this->rango($f1, $c1, $f2, $c2))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::BORDE);
    }

    /**
     * Excel no ajusta solo el alto de las celdas combinadas: se calcula con las líneas que ocupa cada texto
     * según el ancho de las columnas que cubre. $partes = [[texto, columnas], ...].
     */
    private function alto(int $f, array $partes, int $tam = 9): void
    {
        $lineas = 1;
        $porCol = self::ANCHO * 1.07 * 9 / $tam;
        foreach ($partes as [$txt, $cols]) {
            $cap = max(1, (int) floor($cols * $porCol));
            $n = 0;
            foreach (explode("\n", (string) $txt) as $l) {
                // Ajuste por palabras, como lo hace Excel al imprimir.
                $largo = 0;
                $n++;
                foreach (preg_split('/\s+/u', $l) as $palabra) {
                    $p = mb_strlen($palabra);
                    if ($largo > 0 && $largo + 1 + $p > $cap) {
                        $n++;
                        $largo = 0;
                    }
                    $largo += ($largo > 0 ? 1 : 0) + $p;
                    while ($largo > $cap) {
                        $n++;
                        $largo -= $cap;
                    }
                }
            }
            $lineas = max($lineas, $n);
        }
        $this->hoja->getRowDimension($f)->setRowHeight(max(15, $lineas * $tam * 1.32 + 4));
    }

    private function imagen(?string $path, string $nombre): ?MemoryDrawing
    {
        if (! $path || ! Storage::exists($path)) {
            return null;
        }
        $gd = @imagecreatefromstring(Storage::get($path));
        if (! $gd) {
            return null;
        }
        imagesavealpha($gd, true);
        $d = new MemoryDrawing;
        $d->setName($nombre)->setImageResource($gd)->setRenderingFunction(MemoryDrawing::RENDERING_PNG)->setMimeType(MemoryDrawing::MIMETYPE_PNG);

        return $d;
    }

    /** Reduce la imagen para que quepa en ancho x alto (px) sin deformarla. */
    private function encajar(MemoryDrawing $d, float $ancho, float $alto): void
    {
        $w = imagesx($d->getImageResource());
        $h = imagesy($d->getImageResource());
        $k = min($ancho / max(1, $w), $alto / max(1, $h), 1);
        $d->setResizeProportional(false);
        $d->setWidth((int) round($w * $k))->setHeight((int) round($h * $k));
    }
}
