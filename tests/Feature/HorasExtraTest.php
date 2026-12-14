<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\HoraExtra;
use App\Models\Incapacidad;
use App\Models\Plantilla;
use App\Models\Registro;
use App\Models\Trabajador;
use App\Models\User;
use App\Support\Novedades;
use App\Support\Recargos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class HorasExtraTest extends TestCase
{
    use RefreshDatabase;

    private function empresa(string $nit = '1'): Empresa
    {
        return Empresa::create(['nombre' => "Empresa $nit", 'nit' => $nit, 'clase_riesgo' => 4]);
    }

    private function usuario(Empresa $e, string $rol, string $email): User
    {
        return User::create(['empresa_id' => $e->id, 'name' => ucfirst($rol), 'email' => $email, 'rol' => $rol, 'password' => 'Clave.12345']);
    }

    private function trabajador(Empresa $e, string $nombre, string $cedula, string $cargo = 'TÉCNICO'): Trabajador
    {
        $t = new Trabajador(['cedula' => $cedula, 'nombre' => $nombre, 'cargo' => $cargo, 'activo' => true]);
        $t->forceFill(['empresa_id' => $e->id])->save();

        return $t;
    }

    private function permiso(Empresa $e, User $u, Trabajador $t, string $estado, array $r): Registro
    {
        $p = Plantilla::withoutGlobalScopes()->where(['empresa_id' => $e->id, 'clave' => 'permiso'])->first();
        $reg = new Registro(['plantilla_id' => $p->id, 'clave' => 'permiso', 'plantilla_version' => 1, 'definicion' => $p->definicion,
            'user_id' => $u->id, 'estado' => $estado, 'respuestas' => ['empleado' => $t->id] + $r]);
        $reg->empresa_id = $e->id;
        $reg->save();

        return $reg;
    }

    public function test_clasifica_las_horas_por_tipo(): void
    {
        // Lunes 14/12/2026: nocturna desde las 7:00 p. m. (Ley 2466 de 2025).
        $this->assertSame(['diurnas' => 2.0, 'nocturnas' => 2.0, 'diurnas_festivo' => 0.0, 'nocturnas_festivo' => 0.0], Recargos::clasificar(Carbon::parse('2026-12-14'), '17:00', '21:00'));
        // Domingo.
        $this->assertSame(4.0, Recargos::clasificar(Carbon::parse('2026-12-13'), '08:00', '12:00')['diurnas_festivo']);
        // Sábado 10:00 p. m. a domingo 2:00 a. m.: pasa la medianoche y entra al domingo.
        $this->assertSame(['diurnas' => 0.0, 'nocturnas' => 2.0, 'diurnas_festivo' => 0.0, 'nocturnas_festivo' => 2.0], Recargos::clasificar(Carbon::parse('2026-12-12'), '22:00', '02:00'));
        // Martes 8 de diciembre: festivo.
        $this->assertSame(1.5, Recargos::clasificar(Carbon::parse('2026-12-08'), '14:00', '15:30')['diurnas_festivo']);
        // Antes de la reforma la noche empezaba a las 9:00 p. m.
        $this->assertSame(['diurnas' => 1.0, 'nocturnas' => 1.0, 'diurnas_festivo' => 0.0, 'nocturnas_festivo' => 0.0], Recargos::clasificar(Carbon::parse('2025-06-03'), '20:00', '22:00'));

        $this->assertSame(['diurnas' => 25, 'nocturnas' => 75, 'diurnas_festivo' => 115, 'nocturnas_festivo' => 165], Recargos::porcentajes(Carbon::parse('2026-12-14')));
        $this->assertSame(100, Recargos::dominical(Carbon::parse('2027-07-01')));
        $this->assertSame(80, Recargos::dominical(Carbon::parse('2026-06-30')));
    }

    public function test_quien_registra_y_quien_consulta(): void
    {
        $e = $this->empresa();
        $t = $this->trabajador($e, 'Carlos Espinosa', '100');
        $operativo = $this->usuario($e, 'operativo', 'op@x.test');
        $auditor = $this->usuario($e, 'auditor', 'au@x.test');
        $datos = ['trabajadores' => [$t->id], 'fecha' => '2026-12-14', 'hora_inicio' => '17:00', 'hora_fin' => '20:00', 'actividad' => 'Daño enlace Llanos'];

        $this->actingAs($operativo)->get(route('horas-extra.index'))->assertForbidden();
        $this->actingAs($operativo)->post(route('horas-extra.store'), $datos)->assertForbidden();
        $this->actingAs($operativo)->get(route('nomina.index'))->assertForbidden();
        $this->actingAs($operativo)->get(route('inicio'))->assertDontSee('Novedades de nómina');

        $this->actingAs($auditor)->get(route('horas-extra.index'))->assertOk();
        $this->actingAs($auditor)->get(route('nomina.index'))->assertOk();
        $this->actingAs($auditor)->post(route('horas-extra.store'), $datos)->assertForbidden();

        foreach (['supervisor', 'admin_sst', 'gerencia', 'gestion_humana', 'superadmin'] as $i => $rol) {
            $u = $this->usuario($e, $rol, "$rol@x.test");
            $this->actingAs($u)->get(route('horas-extra.create'))->assertOk()->assertSee('Carlos Espinosa');
            $this->actingAs($u)->post(route('horas-extra.store'), ['fecha' => '2026-12-'.(1 + $i)] + $datos)->assertRedirect()->assertSessionHasNoErrors();
            $this->actingAs($u)->get(route('inicio'))->assertSee('Novedades de nómina');
        }
        $this->assertSame(5, HoraExtra::count());
    }

    public function test_registro_en_grupo_cruces_y_aprobacion(): void
    {
        Carbon::setTestNow('2026-12-14 10:00');
        $e = $this->empresa();
        $sup = $this->usuario($e, 'supervisor', 'sup@x.test');
        $a = $this->trabajador($e, 'Carlos Espinosa', '100');
        $b = $this->trabajador($e, 'Diego Correa', '200', 'AUX. TÉCNICO');
        $ajeno = $this->trabajador($this->empresa('2'), 'De otra empresa', '300');

        $this->actingAs($sup)->post(route('horas-extra.store'), ['trabajadores' => [$a->id, $ajeno->id], 'fecha' => '2026-12-12', 'hora_inicio' => '22:00', 'hora_fin' => '02:00', 'actividad' => 'X'])
            ->assertSessionHasErrors('trabajadores.1');

        $this->actingAs($sup)->post(route('horas-extra.store'), ['trabajadores' => [$a->id, $b->id], 'fecha' => '2026-12-12', 'hora_inicio' => '22:00', 'hora_fin' => '02:00', 'actividad' => 'Daño enlace Llanos'])
            ->assertSessionHasNoErrors();
        $h = HoraExtra::where('trabajador_id', $a->id)->first();
        $this->assertSame([4.0, 2.0, 2.0, 'pendiente'], [$h->horas, $h->nocturnas, $h->nocturnas_festivo, $h->estado]);

        // Se cruza con el turno anterior (que terminó el domingo a las 2:00 a. m.).
        $this->actingAs($sup)->post(route('horas-extra.store'), ['trabajadores' => [$a->id], 'fecha' => '2026-12-13', 'hora_inicio' => '01:00', 'hora_fin' => '03:00', 'actividad' => 'Otra'])
            ->assertSessionHasErrors('trabajadores');
        $this->actingAs($sup)->post(route('horas-extra.store'), ['trabajadores' => [$a->id], 'fecha' => '2026-12-13', 'hora_inicio' => '02:00', 'hora_fin' => '03:00', 'actividad' => 'Otra'])
            ->assertSessionHasNoErrors();

        $this->actingAs($sup)->get(route('horas-extra.index', ['desde' => '2026-12-01', 'hasta' => '2026-12-15']))->assertOk()->assertSee('Diego Correa')->assertSee('Aprobar marcados');

        $this->actingAs($sup)->post(route('horas-extra.aprobar'), ['ids' => [$h->id]])->assertSessionHasNoErrors();
        $h->refresh();
        $this->assertSame(['aprobada', $sup->id], [$h->estado, $h->aprobado_por]);
        $this->actingAs($sup)->get(route('horas-extra.edit', $h))->assertForbidden();
        $this->actingAs($sup)->delete(route('horas-extra.destroy', $h))->assertForbidden();

        $this->actingAs($sup)->post(route('horas-extra.reabrir', $h));
        $this->actingAs($sup)->put(route('horas-extra.update', $h), ['trabajador_id' => $a->id, 'fecha' => '2026-12-12', 'hora_inicio' => '22:00', 'hora_fin' => '01:00', 'actividad' => 'Corregida'])
            ->assertSessionHasNoErrors();
        $this->assertSame([3.0, 'pendiente'], [$h->fresh()->horas, $h->fresh()->estado]);

        $otra = HoraExtra::where('trabajador_id', $b->id)->first();
        $this->actingAs($sup)->post(route('horas-extra.rechazar', $otra), ['motivo' => 'No estaba programado'])->assertSessionHasNoErrors();
        $this->assertSame('rechazada', $otra->fresh()->estado);

        // Otra empresa no ve ni toca estos registros.
        $otraEmpresa = $this->usuario(Empresa::where('nit', '2')->first(), 'supervisor', 's2@x.test');
        $this->actingAs($otraEmpresa)->get(route('horas-extra.index', ['desde' => '2026-12-01', 'hasta' => '2026-12-15']))->assertDontSee('Carlos Espinosa');
        $this->actingAs($otraEmpresa)->post(route('horas-extra.aprobar'), ['ids' => [$otra->id]]);
        $this->assertSame('rechazada', $otra->fresh()->estado);
        $this->actingAs($otraEmpresa)->get(route('horas-extra.edit', $otra))->assertNotFound();
        Carbon::setTestNow();
    }

    public function test_reporte_de_novedades_de_nomina(): void
    {
        Carbon::setTestNow('2026-12-14 10:00');
        $e = $this->empresa();
        $gh = $this->usuario($e, 'gestion_humana', 'gh@x.test');
        $a = $this->trabajador($e, 'Carlos Espinosa', '100');
        $b = $this->trabajador($e, 'Sergio Elorza', '200', 'CONDUCTOR');
        $c = $this->trabajador($e, 'Samuel Mazo', '300');

        $hacer = fn (Trabajador $t, string $fecha, string $i, string $f, string $estado = 'aprobada') => (new HoraExtra(['trabajador_id' => $t->id, 'fecha' => $fecha, 'hora_inicio' => $i, 'hora_fin' => $f, 'actividad' => 'Daño enlace Llanos', 'estado' => $estado]))
            ->forceFill(['empresa_id' => $e->id, 'user_id' => $gh->id, 'aprobado_por' => $estado === 'aprobada' ? $gh->id : null, 'aprobado_at' => now()])->calcular()->save();
        $hacer($a, '2026-12-01', '17:00', '20:00');   // 2 diurnas + 1 nocturna
        $hacer($a, '2026-12-13', '08:00', '12:00');   // 4 dominicales diurnas
        $hacer($b, '2026-12-13', '08:00', '12:00', 'pendiente');
        $hacer($b, '2026-12-20', '08:00', '12:00');   // fuera de la quincena

        $this->permiso($e, $gh, $b, 'aprobado', ['modalidad' => 'Horas', 'fecha_permiso' => '2026-12-04', 'hora_salida' => '08:00', 'hora_regreso' => '11:00', 'total_horas' => 3, 'motivo' => 'Cita médica', 'remunerado' => 'Si']);
        $this->permiso($e, $gh, $c, 'aprobado', ['modalidad' => 'Días', 'fecha_permiso' => '2026-12-14', 'desde' => '2026-12-14', 'hasta' => '2026-12-17', 'total_dias' => 4, 'motivo' => 'Calamidad doméstica', 'remunerado' => 'No']);
        $this->permiso($e, $gh, $a, 'borrador', ['modalidad' => 'Días', 'fecha_permiso' => '2026-12-10', 'desde' => '2026-12-10', 'hasta' => '2026-12-10', 'total_dias' => 1, 'motivo' => 'Diligencia personal']);
        $this->permiso($e, $gh, $a, 'rechazado', ['modalidad' => 'Días', 'fecha_permiso' => '2026-12-11', 'desde' => '2026-12-11', 'hasta' => '2026-12-11', 'total_dias' => 1, 'motivo' => 'Rechazado']);
        $inc = new Incapacidad(['trabajador_id' => $c->id, 'origen' => 'enfermedad_general', 'desde' => '2026-12-09', 'hasta' => '2026-12-12', 'dias' => 4]);
        $inc->forceFill(['empresa_id' => $e->id, 'registrado_por' => $gh->id])->save();

        $q = ['desde' => '2026-12-01', 'hasta' => '2026-12-15'];
        $this->actingAs($gh)->get(route('nomina.index', $q))->assertOk()
            ->assertSee('Carlos Espinosa')->assertSee('Sergio Elorza')->assertSee('Samuel Mazo')
            ->assertSee('1 registro de horas extra sin aprobar', false)->assertSee('1 permiso en trámite')->assertDontSee('Rechazado');

        $d = Novedades::periodo(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-15'));
        $fila = fn (Trabajador $t) => $d['resumen']->first(fn ($f) => $f['trabajador']->id === $t->id);
        $this->assertSame(['diurnas' => 2.0, 'nocturnas' => 1.0, 'diurnas_festivo' => 4.0, 'nocturnas_festivo' => 0.0], $fila($a)['tipos']);
        $this->assertSame(7.0, $fila($a)['total_extra']);
        $this->assertSame(3.0, $fila($b)['permiso_rem_horas']);
        $this->assertSame(0.0, $fila($b)['total_extra']);
        $this->assertSame([2, 4], [$fila($c)['permiso_norem_dias'], $fila($c)['incapacidad_dias']]);

        // Excel: la primera hoja sigue el formato de horas extras.
        $res = $this->actingAs($gh)->get(route('nomina.exportar', ['excel'] + $q))->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'nom');
        file_put_contents($tmp, $res->streamedContent());
        $libro = IOFactory::load($tmp);
        $this->assertSame(['Horas extras', 'Resumen nómina', 'Permisos', 'Incapacidades'], $libro->getSheetNames());
        $s = $libro->getSheet(0);
        $this->assertStringContainsString('FORMATO DE HORAS EXTRAS', $s->getCell('A1')->getValue());
        $this->assertSame('Nombre', $s->getCell('B5')->getValue());
        $this->assertSame('CARLOS ESPINOSA', mb_strtoupper($s->getCell('B6')->getValue()));
        $this->assertEquals(7, $s->getCell('I8')->getCalculatedValue());
        $this->assertSame('GESTION_HUMANA', $s->getCell('C3')->getValue()); // elaborado por
        if ($dir = getenv('EXCEL_MUESTRAS')) {
            copy($tmp, "$dir/novedades-nomina.xlsx");
        }
        unlink($tmp);

        $pdf = $this->actingAs($gh)->get(route('nomina.exportar', ['pdf'] + $q))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        if ($dir = getenv('EXCEL_MUESTRAS')) {
            file_put_contents("$dir/novedades-nomina.pdf", $pdf->getContent());
        }
        Carbon::setTestNow();
    }
}
