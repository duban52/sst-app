<?php

namespace App\Support;

use App\Models\Empresa;
use App\Models\HoraExtra;
use App\Models\Incapacidad;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Novedades de nómina en Excel. La primera hoja sigue el "Formato de horas extras" que la empresa ya usaba
 * (período, elaborado por, Nº, nombre, C.C., cargo, fecha, actividad, cantidad, aprobación), con el reparto por tipo.
 * Luego: resumen por trabajador, permisos e incapacidades.
 */
class NovedadesExcel
{
    private const CORTOS = ['diurnas' => 'Extra diurna', 'nocturnas' => 'Extra nocturna', 'diurnas_festivo' => 'Dom./fest. diurna', 'nocturnas_festivo' => 'Dom./fest. nocturna'];

    private array $marca;

    public function __construct(private ?Empresa $empresa, private Carbon $desde, private Carbon $hasta, private array $d, private User $elaboro)
    {
        $this->marca = array_map(fn ($c) => strtoupper(ltrim($c, '#')), ($empresa ?? new Empresa)->paleta());
    }

    public static function descargar(?Empresa $empresa, Carbon $desde, Carbon $hasta, array $datos, User $elaboro, string $archivo)
    {
        $libro = (new self($empresa, $desde, $hasta, $datos, $elaboro))->libro();

        return response()->streamDownload(function () use ($libro) {
            (new Xlsx($libro))->save('php://output');
            $libro->disconnectWorksheets();
        }, Str::slug($archivo).'-'.now()->format('Ymd').'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function libro(): Spreadsheet
    {
        $libro = new Spreadsheet;
        $libro->getProperties()->setCreator($this->empresa?->nombre ?? 'SST')->setTitle('Novedades de nómina');
        $libro->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
        $libro->getDefaultStyle()->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        $this->horasExtra($libro->getActiveSheet());
        $this->resumen($libro->createSheet());
        $this->permisos($libro->createSheet());
        $this->incapacidades($libro->createSheet());
        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    private function horasExtra(Worksheet $s): void
    {
        $s->setTitle('Horas extras');
        $pct = $this->d['porcentajes'];
        $cols = ['Nº' => 5, 'Nombre' => 28, 'C.C' => 13, 'Cargo' => 16, 'Fecha de hora extra' => 12, 'Hora inicio' => 8, 'Hora fin' => 8, 'Actividad realizada' => 36, 'Cantidad de horas extras' => 10];
        foreach (self::CORTOS as $k => $l) {
            $cols[$l.' ('.$pct[$k].' %)'] = 11;
        }
        $n = count($cols);
        $ult = $this->col($n);

        $s->setCellValue('A1', 'FORMATO DE HORAS EXTRAS'.($this->empresa ? '          '.Str::upper($this->empresa->nombre) : ''));
        $s->mergeCells("A1:{$ult}1");
        $s->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $s->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $s->getRowDimension(1)->setRowHeight(26);
        $s->getStyle("A1:{$ult}1")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THICK)->getColor()->setRGB($this->marca['600']);

        $s->setCellValue('A2', 'Período entre:');
        $s->mergeCells('A2:B2');
        $this->fecha($s, 'C2', $this->desde);
        $s->setCellValue('D2', 'y');
        $this->fecha($s, 'E2', $this->hasta);
        $s->setCellValue('A3', 'Elaborado por:');
        $s->mergeCells('A3:B3');
        $s->setCellValue('C3', Str::upper($this->elaboro->name));
        $s->mergeCells('C3:F3');
        $s->getStyle('A2:A3')->getFont()->setBold(true);
        $s->getStyle('C2:E2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        $f = 5;
        $this->encabezados($s, $f, array_keys($cols));
        $s->getRowDimension($f)->setRowHeight(48);
        foreach (array_values($cols) as $i => $w) {
            $s->getColumnDimension($this->col($i + 1))->setWidth($w);
        }
        $ini = $f + 1;
        foreach ($this->d['horas'] as $i => $h) {
            $f++;
            $s->fromArray([$i + 1, $h->trabajador->nombre, $h->trabajador->cedula, $h->trabajador->cargo, null, $h->hora_inicio, $h->hora_fin, $h->actividad, $h->horas], null, "A$f");
            $this->fecha($s, "E$f", $h->fecha);
            $this->texto($s, "C$f", $h->trabajador->cedula);
            foreach (array_keys(HoraExtra::TIPOS) as $j => $k) {
                $s->setCellValue($this->col(10 + $j)."$f", $h->$k ?: null);
            }
        }
        if ($this->d['horas']->isEmpty()) {
            $f++;
            $s->setCellValue("B$f", 'No hay horas extra aprobadas en este período.');
        }
        $f++;
        $s->setCellValue("H$f", 'TOTAL');
        foreach (range(9, $n) as $c) {
            $L = $this->col($c);
            $s->setCellValue("$L$f", "=SUM({$L}{$ini}:{$L}".($f - 1).')');
        }
        $s->getStyle("A$f:{$ult}$f")->getFont()->setBold(true);
        $this->cuadricula($s, 5, $f, $n);
        $s->getStyle("I$ini:{$ult}$f")->getNumberFormat()->setFormatCode('0.##');
        $s->getStyle("B$ini:{$ult}$f")->getAlignment()->setWrapText(true);
        $s->getStyle("A$ini:A$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $s->getStyle("E$ini:G$f")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $f += 2;
        $aprobo = $this->d['horas']->max('aprobado_at');
        foreach ([
            'Aprobado por:' => $this->d['aprobadores']->pluck('name')->implode(', '),
            'Cargo:' => $this->d['aprobadores']->map(fn ($u) => User::ROLES[$u->rol] ?? $u->rol)->unique()->implode(', '),
            'Fecha de aprobación:' => $aprobo ? Carbon::parse($aprobo)->format('d/m/Y') : '',
            'Firma del aprobador:' => '',
        ] as $l => $v) {
            $s->setCellValue("A$f", $l);
            $s->mergeCells("A$f:B$f");
            $s->setCellValue("C$f", $v);
            $s->mergeCells("C$f:F$f");
            $s->getStyle("C$f:F$f")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN);
            $s->getStyle("A$f")->getFont()->setBold(true);
            $f++;
        }
        if ($this->d['horas_pendientes']) {
            $f++;
            $s->setCellValue("A$f", "Hay {$this->d['horas_pendientes']} registros de horas extra sin aprobar en el período: no se incluyen.");
            $s->getStyle("A$f")->getFont()->getColor()->setRGB('B45309');
        }
        $f++;
        $s->setCellValue("A$f", 'Horas calculadas con la hora de inicio y fin: nocturna desde las '.(Recargos::inicioNocturna($this->hasta) - 12)
            .':00 p. m. hasta las 6:00 a. m.; dominical o festiva si cae en domingo o festivo. Recargos según el CST y la Ley 2466 de 2025.');
        $s->getStyle("A$f")->getFont()->setSize(8)->getColor()->setRGB('6B7280');

        $this->imprimir($s, 5, true);
    }

    private function resumen(Worksheet $s): void
    {
        $s->setTitle('Resumen nómina');
        $pct = $this->d['porcentajes'];
        $titulos = ['Nº', 'Nombre', 'C.C', 'Cargo'];
        foreach (self::CORTOS as $k => $l) {
            $titulos[] = $l.' ('.$pct[$k].' %)';
        }
        array_push($titulos, 'Total horas extra', 'Permiso remunerado (días)', 'Permiso remunerado (horas)', 'Permiso no remunerado (días)', 'Permiso no remunerado (horas)', 'Incapacidad (días)', 'Nota');
        $f = $this->titulo($s, 'NOVEDADES DE NÓMINA', count($titulos));
        $this->encabezados($s, $f, $titulos);
        $s->getRowDimension($f)->setRowHeight(48);
        $ini = $f + 1;
        foreach ($this->d['resumen'] as $i => $r) {
            $f++;
            $s->fromArray([$i + 1, $r['trabajador']->nombre, $r['trabajador']->cedula, $r['trabajador']->cargo,
                ...array_map(fn ($v) => $v ?: null, array_values($r['tipos'])), $r['total_extra'] ?: null,
                $r['permiso_rem_dias'] ?: null, $r['permiso_rem_horas'] ?: null, $r['permiso_norem_dias'] ?: null, $r['permiso_norem_horas'] ?: null,
                $r['incapacidad_dias'] ?: null, $r['nota']], null, "A$f", true);
            $this->texto($s, "C$f", $r['trabajador']->cedula);
        }
        $f++;
        $s->setCellValue("D$f", 'TOTAL');
        foreach (range(5, count($titulos) - 1) as $c) {
            $L = $this->col($c);
            $s->setCellValue("$L$f", "=SUM({$L}{$ini}:{$L}".($f - 1).')');
        }
        $s->getStyle("A$f:".$this->col(count($titulos))."$f")->getFont()->setBold(true);
        $this->cuadricula($s, $ini - 1, $f, count($titulos));
        $s->getStyle("E$ini:".$this->col(count($titulos) - 1)."$f")->getNumberFormat()->setFormatCode('0.##');
        foreach ([5, 28, 13, 16, 11, 11, 11, 11, 10, 11, 11, 11, 11, 10, 24] as $i => $w) {
            $s->getColumnDimension($this->col($i + 1))->setWidth($w);
        }
        $f += 2;
        $s->setCellValue("A$f", 'Solo suman las horas extra y los permisos aprobados. Un permiso sin remuneración definida se toma como remunerado.');
        $s->getStyle("A$f")->getFont()->setSize(8)->getColor()->setRGB('6B7280');
        $this->imprimir($s, $ini - 1, true);
    }

    private function permisos(Worksheet $s): void
    {
        $s->setTitle('Permisos');
        $titulos = ['No.', 'Nombre', 'C.C', 'Cargo', 'Fecha', 'Por', 'Horas', 'Días en el período', 'Motivo', 'Remunerado', 'Cruza con horas extra', 'Estado'];
        $f = $this->titulo($s, 'PERMISOS LABORALES', count($titulos));
        $this->encabezados($s, $f, $titulos);
        $ini = $f;
        foreach ($this->d['permisos'] as $p) {
            $f++;
            $s->fromArray([$p['registro']->id, $p['trabajador']?->nombre, $p['trabajador']?->cedula, $p['trabajador']?->cargo, $p['fecha'], $p['modalidad'],
                $p['horas'] ?: null, $p['dias'] ?: null, $p['motivo'], $p['remunerado'] ?? 'Sin definir', $p['cruza_extras'], $p['estado']], null, "A$f", true);
            $this->texto($s, "C$f", $p['trabajador']?->cedula);
            if (! $p['aprobado']) {
                $s->getStyle("L$f")->getFont()->getColor()->setRGB('B45309');
            }
        }
        if ($this->d['permisos']->isEmpty()) {
            $s->setCellValue('B'.(++$f), 'No hay permisos en este período.');
        }
        $this->cuadricula($s, $ini, $f, count($titulos));
        foreach ([7, 28, 13, 16, 22, 7, 8, 9, 32, 11, 11, 18] as $i => $w) {
            $s->getColumnDimension($this->col($i + 1))->setWidth($w);
        }
        $this->imprimir($s, $ini, true);
    }

    private function incapacidades(Worksheet $s): void
    {
        $s->setTitle('Incapacidades');
        $titulos = ['Nombre', 'C.C', 'Cargo', 'Origen', 'Prórroga', 'Desde', 'Hasta', 'Días totales', 'Días en el período'];
        $f = $this->titulo($s, 'INCAPACIDADES', count($titulos));
        $this->encabezados($s, $f, $titulos);
        $ini = $f;
        foreach ($this->d['incapacidades'] as $x) {
            $f++;
            $i = $x['incapacidad'];
            $s->fromArray([$x['trabajador']?->nombre, $x['trabajador']?->cedula, $x['trabajador']?->cargo, Incapacidad::ORIGENES[$i->origen] ?? $i->origen,
                $i->prorroga ? 'Sí' : 'No', null, null, $i->dias, $x['dias']], null, "A$f", true);
            $this->texto($s, "B$f", $x['trabajador']?->cedula);
            $this->fecha($s, "F$f", $i->desde);
            $this->fecha($s, "G$f", $i->hasta);
        }
        if ($this->d['incapacidades']->isEmpty()) {
            $s->setCellValue('A'.(++$f), 'No hay incapacidades en este período.');
        }
        $this->cuadricula($s, $ini, $f, count($titulos));
        foreach ([28, 13, 16, 22, 9, 11, 11, 10, 10] as $i => $w) {
            $s->getColumnDimension($this->col($i + 1))->setWidth($w);
        }
        $this->imprimir($s, $ini, false);
    }

    // ------------------------------------------------------------------ apoyo

    /** Título, empresa y período; devuelve la fila de los encabezados. */
    private function titulo(Worksheet $s, string $titulo, int $n): int
    {
        $ult = $this->col($n);
        $s->setCellValue('A1', $titulo.($this->empresa ? ' · '.Str::upper($this->empresa->nombre) : ''));
        $s->mergeCells("A1:{$ult}1");
        $s->getStyle('A1')->getFont()->setBold(true)->setSize(12);
        $s->getStyle("A1:{$ult}1")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THICK)->getColor()->setRGB($this->marca['600']);
        $s->setCellValue('A2', 'Período entre el '.$this->desde->format('d/m/Y').' y el '.$this->hasta->format('d/m/Y').' · Elaborado por: '.$this->elaboro->name);
        $s->mergeCells("A2:{$ult}2");

        return 4;
    }

    private function encabezados(Worksheet $s, int $f, array $titulos): void
    {
        $s->fromArray($titulos, null, "A$f");
        $r = "A$f:".$this->col(count($titulos)).$f;
        $s->getStyle($r)->getFont()->setBold(true);
        $s->getStyle($r)->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $s->getStyle($r)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($this->marca['50']);
    }

    private function cuadricula(Worksheet $s, int $f1, int $f2, int $n): void
    {
        $s->getStyle("A$f1:".$this->col($n).$f2)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('9CA3AF');
    }

    private function fecha(Worksheet $s, string $celda, Carbon $d): void
    {
        $s->setCellValue($celda, FechaExcel::PHPToExcel($d->copy()->startOfDay()));
        $s->getStyle($celda)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
    }

    /** Cédulas como texto: no se alinean como número ni pierden ceros. */
    private function texto(Worksheet $s, string $celda, ?string $v): void
    {
        $s->setCellValueExplicit($celda, (string) $v, DataType::TYPE_STRING);
    }

    private function imprimir(Worksheet $s, int $filaTitulos, bool $horizontal): void
    {
        $s->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_LETTER)
            ->setOrientation($horizontal ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT)
            ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd($filaTitulos, $filaTitulos);
        $s->getPageMargins()->setTop(0.5)->setBottom(0.5)->setLeft(0.4)->setRight(0.4);
        $s->freezePane('A'.($filaTitulos + 1));
    }

    private function col(int $n): string
    {
        return Coordinate::stringFromColumnIndex($n);
    }
}
