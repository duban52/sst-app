<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Plantilla;
use App\Models\Registro;
use App\Models\Trabajador;
use App\Models\User;
use App\Support\Formato;
use App\Support\PlantillasBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Identidad corporativa por empresa y formatos personalizables (pedido del 2026-12-09). */
class PersonalizacionTest extends TestCase
{
    use RefreshDatabase;

    private const FIRMA = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private function escenario(string $rol = 'admin_sst', string $nit = '1'): array
    {
        $empresa = Empresa::create(['nombre' => "Empresa $nit", 'nit' => $nit, 'clase_riesgo' => 4]);
        $user = User::create(['empresa_id' => $empresa->id, 'name' => 'Ana', 'email' => "u$nit@x.test", 'rol' => $rol, 'password' => 'Clave.12345']);
        $t = new Trabajador(['cedula' => "10$nit", 'nombre' => 'Ana', 'arl' => 'SURA', 'licencia_vence' => now()->addYear()->toDateString(),
            'alturas_certificado_vence' => now()->addYear()->toDateString(), 'activo' => true]);
        $t->forceFill(['empresa_id' => $empresa->id, 'user_id' => $user->id, 'apto_alturas' => true])->save();

        return [$empresa, $user, $t];
    }

    private function superadmin(): User
    {
        return User::create(['name' => 'Super', 'email' => 's@x.test', 'rol' => 'superadmin', 'password' => 'Clave.12345'])->fresh();
    }

    private function datosEmpresa(Empresa $e, array $extra = []): array
    {
        return ['nombre' => $e->nombre, 'nit' => $e->nit, 'clase_riesgo' => $e->clase_riesgo, 'activo' => 1] + $extra;
    }

    /** Respuestas válidas para cualquier formato. */
    private function llenar(array $def, Trabajador $t): array
    {
        $r = [];
        foreach (Formato::campos($def) as $c) {
            $r[$c['id']] = match ($c['tipo']) {
                'select', 'check' => $c['opciones'][0], 'multi' => [], 'date' => today()->toDateString(), 'time' => '08:00',
                'trabajadores' => [$t->id], 'persona' => $t->id, 'pasos' => [['paso' => 'Subir', 'peligros' => '11', 'controles' => 'Arnés']],
                'number' => 1, 'archivo', 'actividad' => null, default => 'x',
            };
        }
        foreach (['condicion_salud', 'medicamentos', 'alcohol_drogas', 'posible_incidente', 'hoyos', 'resbalar', 'redes_energizadas', 'transito', 'clima'] as $k) {
            $r[$k] = 'No';
        }
        $r['distancias'] = $r['seguro_proceder'] = 'Si';

        return $r;
    }

    /** Guarda en el editor una definición modificada por $cambio. */
    private function editar(User $u, string $clave, callable $cambio)
    {
        $p = Plantilla::deClave($clave);
        $def = $cambio($p->definicion);

        return $this->actingAs($u)->put(route('plantillas.update', $p), ['nombre' => $p->nombre, 'codigo' => $p->codigo, 'definicion' => json_encode($def)]);
    }

    /** Textos de un .xlsx descargado. */
    private function textosExcel(string $contenido): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($tmp, $contenido);
        $zip = new \ZipArchive;
        $zip->open($tmp);
        $xml = $zip->getFromName('xl/sharedStrings.xml') ?: '';
        for ($i = 1; $hoja = $zip->getFromName("xl/worksheets/sheet$i.xml"); $i++) {
            $xml .= $hoja;
        }
        $zip->close();
        unlink($tmp);

        return html_entity_decode($xml);
    }

    public function test_superadmin_personaliza_colores_logo_y_opciones_de_la_empresa(): void
    {
        Storage::fake();
        [$empresa, $admin] = $this->escenario();
        [$otra, $ajeno] = $this->escenario('admin_sst', '2');
        $super = $this->superadmin();

        $this->actingAs($super)->get(route('empresas.edit', $empresa))->assertOk()->assertSee('Identidad corporativa');
        $this->actingAs($super)->put(route('empresas.update', $empresa), $this->datosEmpresa($empresa, [
            'usar_marca' => 1, 'color_primario' => '#0f766e', 'color_secundario' => '',
            'logo' => UploadedFile::fake()->image('logo.png', 300, 100),
            'ajustes' => ['nombre_corto' => 'Telecom', 'encabezado' => 'SG-SST TELECOM S.A.S.', 'pie' => 'Documento controlado', 'jornada' => 'lun-vie', 'festivos' => '1'],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('empresas.index'));

        $empresa->refresh();
        $this->assertSame('#0f766e', $empresa->color_primario);
        $this->assertNotNull($empresa->logo_path);
        Storage::assertExists($empresa->logo_path);
        // Solo se guarda lo que difiere del estándar (los festivos se dejaron como estaban).
        $this->assertSame(['nombre_corto' => 'Telecom', 'encabezado' => 'SG-SST TELECOM S.A.S.', 'pie' => 'Documento controlado', 'jornada' => 'lun-vie'], $empresa->ajustes);
        $this->assertTrue($empresa->ajuste('festivos'));
        $this->assertSame('#0f766e', $empresa->paleta()['600']);
        $this->assertSame(Empresa::mezclar('#0f766e', '#000000', 0.2), $empresa->paleta()['700']);

        // La interfaz de sus usuarios toma los colores, el logo y el nombre corto; la de otra empresa no.
        $this->actingAs($admin)->get('/')->assertOk()->assertSee('--color-marca-600: #0f766e', false)
            ->assertSee(route('marca.logo', $empresa), false)->assertSee('Telecom');
        $this->actingAs($ajeno)->get('/')->assertOk()->assertDontSee('--color-marca-600: #0f766e', false);
        $this->actingAs($admin)->get(route('marca.logo', $empresa))->assertOk();
        $this->actingAs($super)->get(route('marca.logo', $empresa))->assertOk();
        $this->actingAs($ajeno)->get(route('marca.logo', $empresa))->assertNotFound();

        // Los PDF llevan logo, encabezado y pie de la empresa.
        $this->actingAs($admin);
        $html = view('pdf.tabla', ['empresa' => $empresa, 'titulo' => 'Prueba', 'hojas' => ['A' => [['Col'], [['x']]]]])->render();
        $this->assertStringContainsString('SG-SST TELECOM S.A.S.', $html);
        $this->assertStringContainsString('Documento controlado', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringContainsString('#0f766e', $html);
        $this->actingAs($admin)->get(route('registros.exportar', ['ats', 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // El reporte de preoperacionales arranca con la jornada de la empresa.
        $this->actingAs($admin)->get(route('reportes.index', 'preoperacional'))->assertOk()->assertSee('<option value="lun-vie" selected', false);

        // Se puede volver al estándar.
        $this->actingAs($super)->put(route('empresas.update', $empresa), $this->datosEmpresa($empresa, ['quitar_logo' => 1, 'ajustes' => ['jornada' => 'lun-sab']]))
            ->assertSessionHasNoErrors();
        $empresa->refresh();
        $this->assertNull($empresa->logo_path);
        $this->assertNull($empresa->color_primario);
        $this->assertNull($empresa->ajustes);
        $this->assertFalse($empresa->tieneMarca());
        $this->actingAs($admin)->get('/')->assertDontSee('--color-marca-600:', false)->assertSee('Empresa 1');
    }

    public function test_color_muy_claro_o_invalido_se_rechaza_y_solo_el_superadmin_cambia_la_marca(): void
    {
        [$empresa, $admin] = $this->escenario();
        $super = $this->superadmin();
        $this->actingAs($super)->put(route('empresas.update', $empresa), $this->datosEmpresa($empresa, ['usar_marca' => 1, 'color_primario' => '#ffee00']))
            ->assertSessionHasErrors('color_primario');
        $this->actingAs($super)->put(route('empresas.update', $empresa), $this->datosEmpresa($empresa, ['usar_marca' => 1, 'color_primario' => 'azul']))
            ->assertSessionHasErrors('color_primario');
        $this->actingAs($super)->put(route('empresas.update', $empresa), $this->datosEmpresa($empresa, ['logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')]))
            ->assertSessionHasErrors('logo');
        $this->actingAs($admin)->put(route('empresas.update', $empresa), $this->datosEmpresa($empresa, ['usar_marca' => 1, 'color_primario' => '#0f766e']))
            ->assertForbidden();
        $this->assertNull($empresa->fresh()->color_primario);
    }

    public function test_los_formatos_estandar_cumplen_sus_campos_del_sistema(): void
    {
        foreach (PlantillasBase::todas() as $clave => [, , $def]) {
            $this->assertSame([], Formato::errores($def, $clave), "Formato $clave");
        }
    }

    public function test_empresa_agrega_quita_y_cambia_preguntas_del_ats_y_salen_en_pdf_excel_y_reportes(): void
    {
        [, $admin, $t] = $this->escenario();
        $this->editar($admin, 'ats', function ($def) {
            $def['secciones'][0]['campos'][] = ['id' => 'orden_trabajo', 'label' => 'Orden de trabajo del cliente', 'tipo' => 'text', 'requerido' => true];
            $def['secciones'][0]['campos'] = array_values(array_filter($def['secciones'][0]['campos'], fn ($c) => $c['id'] !== 'area'));
            foreach ($def['secciones'][0]['campos'] as &$c) {
                if ($c['id'] === 'ubicacion') {
                    $c['label'] = 'Dirección del cliente';
                }
            }

            return $def;
        })->assertSessionHasNoErrors()->assertRedirect(route('plantillas.index'));

        $p = Plantilla::deClave('ats');
        $this->assertSame(2, $p->version);
        $this->actingAs($admin)->get(route('plantillas.index'))->assertSee('Personalizado');
        $this->actingAs($admin)->get(route('registros.create', 'ats'))->assertOk()->assertSee('Orden de trabajo del cliente')->assertSee('Dirección del cliente')->assertDontSee('Área o proceso');

        // La pregunta nueva es obligatoria y se guarda; la quitada ya no se pide.
        $r = $this->llenar($p->definicion, $t);
        $this->actingAs($admin)->post(route('registros.store', 'ats'), ['r' => array_diff_key($r, ['orden_trabajo' => 1])])->assertSessionHasErrors('r.orden_trabajo');
        $this->actingAs($admin)->post(route('registros.store', 'ats'), ['r' => ['orden_trabajo' => 'OT-778'] + $r])->assertSessionHasNoErrors();
        $reg = Registro::where('clave', 'ats')->firstOrFail();
        $this->assertSame('OT-778', $reg->valor('orden_trabajo'));
        $this->assertArrayNotHasKey('area', $reg->respuestas);

        $this->actingAs($admin)->get(route('registros.show', $reg))->assertSee('Orden de trabajo del cliente')->assertSee('OT-778');
        $this->actingAs($admin)->get(route('registros.imprimir', $reg))->assertSee('OT-778');
        $pdf = $this->actingAs($admin)->get(route('registros.pdf', $reg))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('OT-778', view('pdf.registro', ['r' => $reg->load('empresa', 'firmas'), 'nombres' => Trabajador::pluck('nombre', 'id')])->render());

        $uno = $this->textosExcel($this->actingAs($admin)->get(route('registros.excel', $reg))->assertOk()->streamedContent());
        $this->assertStringContainsString('Orden de trabajo del cliente', $uno);
        $this->assertStringContainsString('OT-778', $uno);
        $listado = $this->textosExcel($this->actingAs($admin)->get(route('registros.exportar', ['ats', 'excel']))->assertOk()->streamedContent());
        $this->assertStringContainsString('Orden de trabajo del cliente', $listado);
        $this->assertStringContainsString('OT-778', $listado);

        // El reporte de actividad cuenta el ATS personalizado como cualquier otro.
        $this->actingAs($admin)->get(route('reportes.index', 'actividad'))->assertOk();

        // Restaurar deja el estándar.
        $this->actingAs($admin)->post(route('plantillas.restaurar', $p))->assertRedirect();
        $this->actingAs($admin)->get(route('plantillas.index'))->assertDontSee('Personalizado');
    }

    public function test_no_se_pueden_quitar_ni_cambiar_los_campos_que_usa_el_sistema(): void
    {
        [, $admin] = $this->escenario();
        $sin = fn ($id) => function ($def) use ($id) {
            foreach ($def['secciones'] as &$s) {
                $s['campos'] = array_values(array_filter($s['campos'], fn ($c) => $c['id'] !== $id));
            }

            return $def;
        };
        $this->editar($admin, 'ats', $sin('ejecutores'))->assertSessionHasErrors('definicion');
        $this->editar($admin, 'alturas', $sin('trabajadores'))->assertSessionHasErrors('definicion');
        $this->editar($admin, 'preop_moto', $sin('mantenimiento'))->assertSessionHasErrors('definicion');
        $this->editar($admin, 'permiso', function ($def) {
            foreach ($def['secciones'] as &$s) {
                foreach ($s['campos'] as &$c) {
                    if ($c['id'] === 'modalidad') {
                        $c['opciones'] = ['Horas'];
                    }
                    if ($c['id'] === 'total_dias') {
                        $c['tipo'] = 'text';
                    }
                }
            }

            return $def;
        })->assertSessionHasErrors('definicion');
        $this->assertSame(1, Plantilla::deClave('permiso')->version);

        // Cambiarles el texto sí se puede, y agregar opciones también.
        $this->editar($admin, 'ats', function ($def) {
            foreach ($def['secciones'] as &$s) {
                foreach ($s['campos'] as &$c) {
                    if ($c['id'] === 'ejecutores') {
                        $c['label'] = 'Técnicos de la cuadrilla';
                    }
                    if ($c['id'] === 'permisos') {
                        $c['opciones'][] = 'Trabajo en postes';
                    }
                }
            }

            return $def;
        })->assertSessionHasNoErrors();
        $this->assertContains('Trabajo en postes', collect(Formato::campos(Plantilla::deClave('ats')->definicion))->firstWhere('id', 'permisos')['opciones']);
        $this->actingAs($admin)->get(route('plantillas.edit', Plantilla::deClave('ats')))->assertOk()->assertSee('Enlazado con: Permiso de trabajo seguro en alturas')->assertSee('Del sistema');
    }

    public function test_pregunta_nueva_con_el_mismo_identificador_pasa_del_permiso_al_ats(): void
    {
        Storage::fake();
        [, $admin, $t] = $this->escenario('supervisor');
        $sst = User::create(['empresa_id' => $admin->empresa_id, 'name' => 'SST', 'email' => 'sst@x.test', 'rol' => 'admin_sst', 'password' => 'Clave.12345']);
        $agregar = function ($def) {
            $def['secciones'][0]['campos'][] = ['id' => 'orden_trabajo', 'label' => 'Orden de trabajo', 'tipo' => 'text'];

            return $def;
        };
        $this->editar($sst, 'alturas', $agregar)->assertSessionHasNoErrors();
        $this->editar($sst, 'ats', $agregar)->assertSessionHasNoErrors();

        $permiso = $this->llenar(Plantilla::deClave('alturas')->definicion, $t);
        $permiso['orden_trabajo'] = 'OT-5521';
        $this->actingAs($admin)->post(route('registros.store', 'alturas'), ['r' => $permiso])->assertSessionHasNoErrors();
        $p = Registro::where('clave', 'alturas')->firstOrFail();

        $this->actingAs($admin)->get(route('registros.create', ['clave' => 'ats', 'desde' => $p->id]))->assertOk()->assertSee('OT-5521');
    }

    public function test_condiciones_y_quien_diligencia_se_configuran_por_empresa(): void
    {
        [$empresa, $admin] = $this->escenario();
        $operativo = User::create(['empresa_id' => $empresa->id, 'name' => 'Op', 'email' => 'op@x.test', 'rol' => 'operativo', 'password' => 'Clave.12345']);
        $this->actingAs($operativo)->get(route('registros.create', 'acta_comite'))->assertOk();

        $this->editar($admin, 'acta_comite', function ($def) {
            $def['crean'] = ['admin_sst', 'supervisor'];
            $def['flujo'] = 'registro';
            $def['secciones'][0]['campos'][] = ['id' => 'motivo_extra', 'label' => 'Motivo de la reunión extraordinaria', 'tipo' => 'text', 'requerido' => true, 'si' => ['tipo', 'Extraordinaria']];

            return $def;
        })->assertSessionHasNoErrors();
        $def = Plantilla::deClave('acta_comite')->definicion;
        $this->assertSame(['admin_sst', 'supervisor'], $def['crean']);
        $this->assertSame('registro', $def['flujo']);
        $this->actingAs($operativo)->get(route('registros.create', 'acta_comite'))->assertForbidden();

        // Una condición debe depender de una pregunta de selección; un rol o flujo inventado no se acepta.
        $this->editar($admin, 'acta_comite', function ($def) {
            $def['secciones'][0]['campos'][] = ['id' => 'raro', 'label' => 'Raro', 'tipo' => 'text', 'si' => ['no_existe', 'x']];

            return $def;
        })->assertSessionHasErrors('definicion');
        $this->editar($admin, 'acta_comite', fn ($def) => ['crean' => ['jefe_supremo']] + $def)->assertSessionHasErrors('definicion');
        $this->editar($admin, 'acta_comite', fn ($def) => ['flujo' => 'magia'] + $def)->assertSessionHasErrors('definicion');
    }

    public function test_acerca_de_muestra_los_creditos_para_todos_los_roles(): void
    {
        [$empresa] = $this->escenario('operativo');
        foreach (['operativo', 'supervisor', 'admin_sst', 'gerencia', 'gestion_humana', 'auditor'] as $i => $rol) {
            $u = User::create(['empresa_id' => $empresa->id, 'name' => "U$i", 'email' => "r$i@x.test", 'rol' => $rol, 'password' => 'Clave.12345']);
            $this->actingAs($u->fresh())->get(route('inicio'))->assertOk()->assertSee(route('acerca'), false);
            $this->get(route('acerca'))->assertOk()->assertSee('Software desarrollado por')->assertSee('Duban Restrepo')
                ->assertSee('© '.now()->year, false)->assertSee('Todos los derechos reservados')->assertSee($empresa->nombre);
        }
        // El superadministrador lo ve aunque no haya elegido empresa.
        $this->actingAs($this->superadmin())->get(route('acerca'))->assertOk()->assertSee('Duban Restrepo');
    }
}
