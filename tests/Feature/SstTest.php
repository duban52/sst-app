<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Incapacidad;
use App\Models\Registro;
use App\Models\Trabajador;
use App\Models\User;
use App\Models\Vehiculo;
use App\Notifications\CodigoAcceso;
use App\Notifications\RestablecerClave;
use App\Notifications\VencimientosProximos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SstTest extends TestCase
{
    use RefreshDatabase;

    private const FIRMA = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** Crea empresa + usuario + trabajador vinculado (+ moto asignada). */
    private function escenario(string $rol = 'operativo', string $nit = '1'): array
    {
        $empresa = Empresa::create(['nombre' => "Empresa $nit", 'nit' => $nit, 'clase_riesgo' => 4]);
        $user = User::create(['empresa_id' => $empresa->id, 'name' => 'Ana', 'email' => "u$nit@x.test", 'rol' => $rol, 'password' => 'Clave.12345']);
        $t = new Trabajador(['cedula' => "10$nit", 'nombre' => 'Ana', 'arl' => 'SURA', 'licencia_vence' => now()->addYear()->toDateString(),
            'alturas_certificado_vence' => now()->addYear()->toDateString(), 'activo' => true]);
        $t->forceFill(['empresa_id' => $empresa->id, 'user_id' => $user->id, 'apto_alturas' => true])->save();
        $moto = new Vehiculo(['tipo' => 'moto', 'placa' => "AAA1{$nit}A", 'kilometraje' => 1000, 'conductor_id' => $t->id,
            'soat_vence' => now()->addYear()->toDateString(), 'tecnomecanica_vence' => now()->addYear()->toDateString(), 'activo' => true]);
        $moto->empresa_id = $empresa->id;
        $moto->save();

        return [$empresa, $user, $t, $moto];
    }

    /** Respuestas válidas para el preoperacional de moto: todo en la primera opción. */
    private function preopMoto(Vehiculo $moto, array $cambios = []): array
    {
        $r = [];
        foreach (\App\Support\Formato::campos(\App\Support\PlantillasBase::moto()) as $c) {
            if (isset($c['opciones'])) {
                $r[$c['id']] = $c['opciones'][0];
            }
        }
        $r['apto_salud'] = 'Si';

        return ['vehiculo_id' => $moto->id, 'kilometraje' => 1100, 'firma' => self::FIRMA, 'r' => array_merge($r, $cambios)];
    }

    public function test_una_empresa_no_ve_registros_de_otra(): void
    {
        [, $userA, , $motoA] = $this->escenario('operativo', '1');
        $this->actingAs($userA)->post(route('registros.store', 'preop_moto'), $this->preopMoto($motoA))->assertRedirect();
        $registro = Registro::withoutGlobalScopes()->firstOrFail();

        [, $userB] = $this->escenario('admin_sst', '2');
        $this->actingAs($userB)->get(route('registros.show', $registro))->assertNotFound();
        $this->actingAs($userB)->get(route('registros.index', 'preop'))->assertDontSee($motoA->placa);
    }

    public function test_preoperacional_recuerda_lo_fijo_y_falla_critica_deja_no_apto(): void
    {
        [, $user, , $moto] = $this->escenario();
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'),
            $this->preopMoto($moto, ['freno_delantero' => 'Malo', 'freno_delantero__obs' => 'Sin pastillas']))->assertRedirect();

        $r = Registro::firstOrFail();
        $this->assertSame('no_apto', $r->resultado);
        $this->assertSame('enviado', $r->estado);
        $this->assertNotNull($r->firmas()->first()->firmado_at);
        $this->assertSame(1100, $moto->fresh()->kilometraje);

        // Al día siguiente: lo marcado se precarga, la condición de salud no.
        $this->actingAs($user)->get(route('registros.create', ['clave' => 'preop_moto', 'vehiculo' => $moto->id]))
            ->assertOk()->assertSee('Sin pastillas')->assertSee('Precargamos');

        // Kilometraje menor al último: rechazado.
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), ['kilometraje' => 900] + $this->preopMoto($moto))
            ->assertSessionHasErrors('kilometraje');
    }

    public function test_falla_sin_observacion_es_rechazada(): void
    {
        [, $user, , $moto] = $this->escenario();
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), $this->preopMoto($moto, ['silla' => 'Malo']))
            ->assertSessionHasErrors('r.silla__obs');
    }

    public function test_permiso_de_alturas_bloquea_trabajador_sin_certificado(): void
    {
        [, $user, $t] = $this->escenario('supervisor');
        $t->update(['alturas_certificado_vence' => now()->subDay()->toDateString()]);
        $r = [];
        foreach (\App\Support\Formato::campos(\App\Support\PlantillasBase::alturas()) as $c) {
            $r[$c['id']] = match ($c['tipo']) {
                'select' => $c['opciones'][0], 'multi' => [], 'date' => today()->toDateString(), 'time' => '08:00',
                'trabajadores' => [$t->id], 'persona' => $t->id, default => 'x',
            };
        }
        $r['condicion_salud'] = $r['medicamentos'] = 'No';
        $this->actingAs($user)->post(route('registros.store', 'alturas'), ['r' => $r])
            ->assertSessionHasErrors('r.trabajadores');

        $t->update(['alturas_certificado_vence' => now()->addYear()->toDateString()]);
        $this->actingAs($user)->post(route('registros.store', 'alturas'), ['r' => $r])->assertSessionHasNoErrors();
        $this->assertSame(5, Registro::firstOrFail()->firmas()->count()); // trabajador + 4 responsables (mismo trabajador, distinto rol)
    }

    public function test_recuperar_clave_envia_correo_sin_revelar_cuentas(): void
    {
        Notification::fake();
        [, $user] = $this->escenario();
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('ok');
        $this->post(route('password.email'), ['email' => 'nadie@x.test'])->assertSessionHas('ok');
        Notification::assertSentTo($user, RestablecerClave::class);
    }

    public function test_operativo_no_entra_a_administracion(): void
    {
        [, $user] = $this->escenario();
        $this->actingAs($user)->get(route('trabajadores.index'))->assertForbidden();
        $this->actingAs($user)->get(route('plantillas.index'))->assertForbidden();
    }

    public function test_superadmin_crea_empresa_con_formatos_y_administrador(): void
    {
        Notification::fake();
        $super = User::create(['name' => 'Super', 'email' => 's@x.test', 'rol' => 'superadmin', 'password' => 'Clave.12345'])->fresh();
        $this->actingAs($super)->get('/')->assertRedirect(route('empresas.index'));
        $this->actingAs($super)->post(route('empresas.store'), [
            'nombre' => 'Nueva', 'nit' => '123', 'clase_riesgo' => 3, 'activo' => 1, 'admin_nombre' => 'Admin', 'admin_email' => 'a@x.test',
        ])->assertRedirect(route('empresas.index'));
        $empresa = Empresa::where('nit', '123')->firstOrFail();
        $this->assertSame(count(\App\Support\PlantillasBase::todas()), $empresa->plantillas()->withoutGlobalScopes()->count());
        Notification::assertSentTo(User::where('email', 'a@x.test')->first(), RestablecerClave::class);
    }

    /** Otra persona (usuario + trabajador) en la misma empresa. */
    private function persona(Empresa $empresa, string $rol, string $n): array
    {
        $u = User::create(['empresa_id' => $empresa->id, 'name' => "Persona $n", 'email' => "p$n@x.test", 'rol' => $rol, 'password' => 'Clave.12345']);
        $t = new Trabajador(['cedula' => "20$n", 'nombre' => "Persona $n", 'activo' => true]);
        $t->forceFill(['empresa_id' => $empresa->id, 'user_id' => $u->id])->save();

        return [$u, $t];
    }

    public function test_permiso_laboral_se_aprueba_con_las_firmas_del_jefe_y_gestion_humana(): void
    {
        [$empresa, $user, $yo] = $this->escenario();
        [$jefeU, $jefe] = $this->persona($empresa, 'supervisor', '1');
        [$ghU, $gh] = $this->persona($empresa, 'gestion_humana', '2');

        // Aunque mande a otro como empleado, la solicitud queda a nombre de quien la hace.
        $this->actingAs($user)->post(route('registros.store', 'permiso'), ['r' => [
            'empleado' => $jefe->id, 'fecha_permiso' => today()->toDateString(), 'modalidad' => 'Horas',
            'hora_salida' => '08:00', 'hora_regreso' => '10:30', 'motivo' => 'Cita médica', 'jefe' => $jefe->id, 'gestion_humana' => $gh->id,
        ]])->assertSessionHasNoErrors();
        $r = Registro::firstOrFail();
        $this->assertSame($yo->id, $r->valor('empleado'));
        $this->assertEquals(2.5, $r->valor('total_horas'));

        $firma = fn ($rol) => $r->firmas()->where('rol', $rol)->firstOrFail();
        // Quien diligenció no puede firmar por el jefe.
        $this->actingAs($user)->post(route('registros.firmar', [$r, $firma('Jefe inmediato')]), ['firma' => self::FIRMA])->assertForbidden();

        $this->actingAs($user)->post(route('registros.firmar', [$r, $firma('Empleado solicitante')]), ['firma' => self::FIRMA]);
        $this->actingAs($jefeU)->post(route('registros.firmar', [$r, $firma('Jefe inmediato')]), ['firma' => self::FIRMA]);
        $this->assertSame('borrador', $r->fresh()->estado);
        $this->actingAs($ghU)->post(route('registros.firmar', [$r, $firma('Auxiliar de gestión humana')]), ['firma' => self::FIRMA]);
        $this->assertSame('aprobado', $r->fresh()->estado);
        $this->assertSame($ghU->id, $r->fresh()->aprobado_por);

        $this->actingAs($ghU)->get(route('ausentismo.index'))->assertOk()->assertSee('Cita médica');
    }

    public function test_incapacidad_calcula_dias_y_solo_la_ven_sst_y_gestion_humana(): void
    {
        [$empresa, $user, $t] = $this->escenario();
        [$ghU] = $this->persona($empresa, 'gestion_humana', '3');
        $this->actingAs($ghU)->post(route('ausentismo.store'), [
            'trabajador_id' => $t->id, 'origen' => 'enfermedad_general', 'desde' => '2026-11-28', 'hasta' => '2026-12-03', 'diagnostico' => 'J06.9',
        ])->assertSessionHasNoErrors();
        $i = Incapacidad::firstOrFail();
        $this->assertSame(6, $i->dias);
        $this->assertSame(3, $i->diasEntre(\Illuminate\Support\Carbon::parse('2026-12-01'), \Illuminate\Support\Carbon::parse('2026-12-31')));
        $this->assertNotSame('J06.9', \Illuminate\Support\Facades\DB::table('incapacidades')->value('diagnostico')); // cifrado en la base
        $this->actingAs($user)->get(route('ausentismo.index'))->assertForbidden();
    }

    public function test_alerta_de_vencimiento_a_30_dias_llega_al_responsable_y_al_trabajador(): void
    {
        Notification::fake();
        [$empresa, $user, $t] = $this->escenario();
        [$admin] = $this->persona($empresa, 'admin_sst', '4');
        $t->update(['licencia_vence' => today()->addDays(30)->toDateString()]);
        $this->artisan('sst:alertas')->assertSuccessful();
        Notification::assertSentTo($admin, VencimientosProximos::class, fn ($n) => $n->items[0]['doc'] === 'Licencia de conducción');
        Notification::assertSentTo($user, VencimientosProximos::class);

        Notification::fake();
        $t->update(['licencia_vence' => today()->addDays(29)->toDateString()]);
        $this->artisan('sst:alertas');
        Notification::assertNothingSent();
    }

    public function test_doble_factor_pide_codigo_del_correo(): void
    {
        Notification::fake();
        [, $user] = $this->escenario();
        $user->forceFill(['dos_factores' => true])->save();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'Clave.12345'])->assertRedirect(route('2fa'));
        $this->assertGuest();
        $codigo = null;
        Notification::assertSentTo($user, CodigoAcceso::class, function ($n) use (&$codigo) {
            $codigo = $n->codigo;

            return true;
        });
        $this->post(route('2fa'), ['codigo' => $codigo === '000000' ? '111111' : '000000'])->assertSessionHasErrors('codigo');
        $this->assertGuest();
        $this->post(route('2fa'), ['codigo' => $codigo])->assertRedirect(route('inicio'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_formato_llenado_sin_conexion_guarda_su_fecha_real(): void
    {
        [, $user, , $moto] = $this->escenario();
        $hace = now()->subHours(5)->startOfSecond();
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), $this->preopMoto($moto) + ['diligenciado_at' => $hace->format('Y-m-d H:i:s')])
            ->assertSessionHasNoErrors();
        $this->assertTrue($hace->eq(Registro::firstOrFail()->diligenciado_at));

        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), ['diligenciado_at' => now()->subDays(4)->format('Y-m-d H:i:s')] + $this->preopMoto($moto))
            ->assertSessionHasErrors('diligenciado_at');
    }

    public function test_admin_crea_inspeccion_propia_y_queda_enviada_al_firmar(): void
    {
        [$empresa, $user, $t] = $this->escenario('admin_sst');
        $this->actingAs($user)->post(route('plantillas.store'), ['nombre' => 'Inspección de herramientas'])->assertRedirect();
        $p = \App\Models\Plantilla::where('clave', 'insp_inspeccion_de_herramientas')->firstOrFail();
        $this->assertSame('registro', $p->definicion['flujo']);

        $this->actingAs($user)->post(route('registros.store', $p->clave), ['r' => ['ubicacion' => 'Bodega', 'item_1' => 'Cumple', 'inspector' => $t->id]])
            ->assertSessionHasNoErrors();
        $r = Registro::firstOrFail();
        $this->actingAs($user)->post(route('registros.firmar', [$r, $r->firmas()->first()]), ['firma' => self::FIRMA]);
        $this->assertSame('enviado', $r->fresh()->estado);
        $this->actingAs($user)->get(route('registros.index', 'inspecciones'))->assertSee('Bodega');
    }
}
