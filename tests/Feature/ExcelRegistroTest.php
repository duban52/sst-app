<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Registro;
use App\Models\Trabajador;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\Formato;
use App\Support\PlantillasBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

/** El Excel de un registro (ATS, permiso, preoperacional) sale como el PDF y listo para imprimir en carta (pedido del 2026-12-10). */
class ExcelRegistroTest extends TestCase
{
    use RefreshDatabase;

    private function png(int $w, int $h, callable $dibujar): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        $dibujar($im);
        ob_start();
        imagepng($im);

        return ob_get_clean();
    }

    private function firma(): string
    {
        return 'data:image/png;base64,'.base64_encode($this->png(300, 100, function ($im) {
            $tinta = imagecolorallocate($im, 17, 24, 39);
            imagesetthickness($im, 3);
            for ($x = 20; $x < 270; $x += 6) {
                imageline($im, $x, (int) (50 + 25 * sin($x / 18)), $x + 6, (int) (50 + 25 * sin(($x + 6) / 18)), $tinta);
            }
        }));
    }

    /** Empresa con marca y logo, supervisor con su trabajador y una moto. */
    private function escenario(): array
    {
        Storage::fake();
        $logo = 'logos/empresa.png';
        Storage::put($logo, $this->png(300, 100, fn ($im) => imagefilledrectangle($im, 10, 20, 290, 80, imagecolorallocate($im, 15, 118, 110))));
        $empresa = Empresa::create(['nombre' => 'Telecom Andina S.A.S.', 'nit' => '900123456-7', 'clase_riesgo' => 4]);
        $empresa->forceFill(['color_primario' => '#0f766e', 'logo_path' => $logo, 'ajustes' => ['pie' => 'Documento controlado']])->save();
        $user = User::create(['empresa_id' => $empresa->id, 'name' => 'Ana Supervisora', 'email' => 'ana@x.test', 'rol' => 'supervisor', 'password' => 'Clave.12345']);
        $t = new Trabajador(['cedula' => '1020304050', 'nombre' => 'Ana Supervisora', 'arl' => 'SURA', 'licencia_vence' => now()->addYear()->toDateString(),
            'alturas_certificado_vence' => now()->addYear()->toDateString(), 'activo' => true]);
        $t->forceFill(['empresa_id' => $empresa->id, 'user_id' => $user->id, 'apto_alturas' => true])->save();
        $moto = new Vehiculo(['tipo' => 'moto', 'placa' => 'XYZ12A', 'marca' => 'Honda', 'kilometraje' => 1000, 'conductor_id' => $t->id,
            'soat_vence' => now()->addYear()->toDateString(), 'tecnomecanica_vence' => now()->addYear()->toDateString(), 'activo' => true]);
        $moto->empresa_id = $empresa->id;
        $moto->save();

        return [$empresa, $user, $t, $moto];
    }

    private function llenar(array $def, Trabajador $t): array
    {
        $r = [];
        foreach (Formato::campos($def) as $c) {
            $r[$c['id']] = match ($c['tipo']) {
                'select', 'check' => $c['opciones'][0], 'multi' => [], 'date' => today()->toDateString(), 'time' => '08:00',
                'trabajadores' => [$t->id], 'persona' => $t->id,
                'pasos' => [['paso' => 'Señalizar y delimitar el área de trabajo', 'peligros' => 'Tránsito vehicular', 'controles' => 'Conos, cinta y chaleco reflectivo'],
                    ['paso' => 'Inspeccionar escalera y equipo de protección contra caídas', 'peligros' => 'Caída de alturas', 'controles' => 'Lista de chequeo del arnés y la escalera'],
                    ['paso' => 'Subir al poste y anclarse', 'peligros' => 'Caída de alturas, riesgo eléctrico', 'controles' => 'Arnés, eslinga con absorbedor, distancia a redes']],
                'number' => 1, 'archivo', 'actividad' => null, default => 'Instalación de fibra óptica en el sector norte',
            };
        }
        foreach (['condicion_salud', 'medicamentos', 'alcohol_drogas', 'posible_incidente', 'hoyos', 'resbalar', 'redes_energizadas', 'transito', 'clima'] as $k) {
            $r[$k] = 'No';
        }
        $r['distancias'] = $r['seguro_proceder'] = 'Si';

        return $r;
    }

    private function hoja($respuesta, string $nombre): Worksheet
    {
        $archivo = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($archivo, $respuesta->streamedContent());
        if ($dir = env('EXCEL_MUESTRAS')) {
            copy($archivo, $dir.'/'.$nombre.'.xlsx');
        }

        return IOFactory::load($archivo)->getActiveSheet();
    }

    private function textos(Worksheet $h): string
    {
        return collect($h->toArray(null, false, false, false))->flatten()->filter()->implode(' | ');
    }

    private function listaParaCarta(Worksheet $h): void
    {
        $ps = $h->getPageSetup();
        $this->assertSame(PageSetup::PAPERSIZE_LETTER, $ps->getPaperSize());
        $this->assertSame(PageSetup::ORIENTATION_PORTRAIT, $ps->getOrientation());
        $this->assertSame(1, $ps->getFitToWidth());
        $this->assertSame(0, $ps->getFitToHeight());
        $this->assertStringStartsWith('A1:L', $ps->getPrintArea());
        $this->assertStringContainsString('Página &P de &N', $h->getHeaderFooter()->getOddFooter());
    }

    public function test_preoperacional_en_excel_con_encabezado_cuadricula_de_chequeo_y_firma(): void
    {
        [, $user, , $moto] = $this->escenario();
        $datos = ['vehiculo_id' => $moto->id, 'kilometraje' => 1100, 'firma' => $this->firma(), 'r' => ['apto_salud' => 'Si']];
        foreach (Formato::campos(PlantillasBase::moto()) as $c) {
            if (isset($c['opciones'])) {
                $datos['r'][$c['id']] ??= $c['opciones'][0];
            }
        }
        $datos['r']['silla'] = 'Malo';
        $datos['r']['silla__obs'] = 'Cojinería rota';
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), $datos)->assertSessionHasNoErrors();
        $r = Registro::firstOrFail();

        $h = $this->hoja($this->actingAs($user)->get(route('registros.excel', $r))->assertOk(), 'preoperacional');
        $this->listaParaCarta($h);
        $txt = $this->textos($h);
        foreach (['Telecom Andina S.A.S.', 'Código: ', 'Registro No. '.$r->id, 'DATOS GENERALES', 'XYZ12A', '1.100 km', 'NOVEDADES', 'Ítem', 'Bueno', 'Obs.: Cojinería rota', 'FIRMAS', 'CC 1020304050', 'Huella'] as $t) {
            $this->assertStringContainsString($t, $txt);
        }
        // Logo y firma van como imágenes.
        $this->assertCount(2, $h->getDrawingCollection());
        // La respuesta "Malo" se marca con X en su columna, en rojo.
        $filas = $h->toArray(null, false, false, true);
        $fila = collect($filas)->search(fn ($f) => stripos((string) $f['A'], 'silla') !== false && in_array('X', $f, true));
        $this->assertNotFalse($fila);
        $x = collect($filas[$fila])->filter(fn ($v) => $v === 'X')->keys()->first();
        $this->assertSame('B91C1C', $h->getStyle($x.$fila)->getFont()->getColor()->getRGB());
    }

    public function test_ats_y_permiso_de_alturas_en_excel_con_paso_a_paso_y_firmas(): void
    {
        [, $user, $t] = $this->escenario();
        $this->actingAs($user)->post(route('registros.store', 'alturas'), ['r' => $this->llenar(PlantillasBase::alturas(), $t)])->assertSessionHasNoErrors();
        $p = Registro::firstOrFail();
        $f = $p->firmas()->firstOrFail();
        $this->actingAs($user)->post(route('registros.firmar', [$p, $f]), ['firma' => $this->firma()])->assertSessionHasNoErrors();

        $h = $this->hoja($this->actingAs($user)->get(route('registros.excel', $p))->assertOk(), 'permiso-alturas');
        $this->listaParaCarta($h);
        $this->assertStringContainsString('Sin firma', $this->textos($h));
        $this->assertCount(2, $h->getDrawingCollection());

        $ats = $this->llenar(PlantillasBase::ats(), $t);
        $this->actingAs($user)->post(route('registros.store', 'ats'), ['r' => $ats])->assertSessionHasNoErrors();
        $a = Registro::where('clave', 'ats')->firstOrFail();
        $h = $this->hoja($this->actingAs($user)->get(route('registros.excel', $a))->assertOk(), 'ats');
        $this->listaParaCarta($h);
        $txt = $this->textos($h);
        foreach (['Paso a paso', 'Peligros', 'Controles', 'Subir al poste y anclarse', 'FIRMAS'] as $s) {
            $this->assertStringContainsString($s, $txt);
        }
    }
}
