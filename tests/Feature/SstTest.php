<?php

namespace Tests\Feature;

use App\Models\Accion;
use App\Models\Actividad;
use App\Models\AplicacionPsicosocial;
use App\Models\Auditoria;
use App\Models\Autoevaluacion;
use App\Models\Documento;
use App\Models\Empresa;
use App\Models\Evento;
use App\Models\Formacion;
use App\Models\Incapacidad;
use App\Models\Indicador;
use App\Models\Mantenimiento;
use App\Models\Mensaje;
use App\Models\MensajeEntrega;
use App\Models\Peligro;
use App\Models\Plantilla;
use App\Models\Queja;
use App\Models\Registro;
use App\Models\RequisitoLegal;
use App\Models\Trabajador;
use App\Models\User;
use App\Models\Vehiculo;
use App\Notifications\CodigoAcceso;
use App\Notifications\EventoReportado;
use App\Notifications\RecordatorioPausa;
use App\Notifications\RestablecerClave;
use App\Notifications\VencimientosProximos;
use App\Support\Estandares0312;
use App\Support\Formato;
use App\Support\Gtc45;
use App\Support\Indicadores;
use App\Support\Matrices;
use App\Support\MatrizLegalBase;
use App\Support\Pesv;
use App\Support\PlantillasBase;
use App\Support\Totp;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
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
        foreach (Formato::campos(PlantillasBase::moto()) as $c) {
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

    public function test_preguntas_se_barajan_por_seccion(): void
    {
        [, $user, , $moto] = $this->escenario();
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'),
            $this->preopMoto($moto, ['freno_delantero' => 'Malo', 'freno_delantero__obs' => 'Sin pastillas']))->assertRedirect();

        $url = route('registros.create', ['clave' => 'preop_moto', 'vehiculo' => $moto->id]);
        $orden = fn () => preg_match_all('/id="campo-([a-z0-9_]+)"/', $this->actingAs($user)->get($url)->getContent(), $m) ? $m[1] : [];
        $primero = $orden();
        $oficial = collect(Formato::campos(PlantillasBase::moto()))->reject(fn ($c) => !empty($c['calculado']))->pluck('id')->all();
        $this->assertEqualsCanonicalizing($oficial, $primero);
        $distinto = false;
        for ($i = 0; $i < 10 && ! $distinto; $i++) {
            $distinto = $orden() !== $primero;
        }
        $this->assertTrue($distinto, 'El orden de las preguntas debería cambiar entre una apertura y otra');

        // Lo de la vez anterior sigue precargado y está el botón de marcar todo.
        $this->actingAs($user)->get($url)->assertOk()->assertSee('cambian de orden')->assertSee('Todo bueno')->assertSee("{ v: 'Malo' }", false);

        // Lo guardado sigue en el orden oficial del formato.
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), ['kilometraje' => 1200] + $this->preopMoto($moto))->assertRedirect();
        $guardado = array_keys(array_filter(Registro::latest('id')->first()->respuestas, fn ($k) => ! str_ends_with($k, '__obs'), ARRAY_FILTER_USE_KEY));
        $this->assertSame(array_values(array_intersect($oficial, $guardado)), array_values(array_intersect($guardado, $oficial)));
    }

    public function test_barajar_respeta_campos_fijos_y_condicionales(): void
    {
        $campos = [
            ['id' => 'fecha', 'tipo' => 'date'],
            ['id' => 'a', 'tipo' => 'check'],
            ['id' => 'a_det', 'tipo' => 'text', 'si' => ['a', 'No']],
            ['id' => 'b', 'tipo' => 'check'],
            ['id' => 'resp', 'tipo' => 'persona'],
            ['id' => 'c', 'tipo' => 'check'],
            ['id' => 'd', 'tipo' => 'check'],
        ];
        $vistos = [];
        for ($i = 0; $i < 60; $i++) {
            $ids = array_column(Formato::barajar($campos), 'id');
            $this->assertSame('fecha', $ids[0]);
            $this->assertCount(7, $ids);
            $this->assertSame(array_search('a', $ids) + 1, array_search('a_det', $ids));
            $this->assertContains(array_search('resp', $ids), [3, 4]);
            $vistos[implode(',', $ids)] = true;
        }
        $this->assertGreaterThan(1, count($vistos));

        // Un formato que no es de inspección ni de alturas no se baraja; la definición puede forzarlo.
        $p = new \App\Models\Plantilla(['clave' => 'capacitacion', 'definicion' => []]);
        $this->assertFalse($p->barajaPreguntas());
        $p->definicion = ['barajar' => true];
        $this->assertTrue($p->barajaPreguntas());
        $this->assertTrue((new \App\Models\Plantilla(['clave' => 'ats', 'definicion' => []]))->barajaPreguntas());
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
        foreach (Formato::campos(PlantillasBase::alturas()) as $c) {
            $r[$c['id']] = match ($c['tipo']) {
                'select', 'check' => $c['opciones'][0], 'multi' => [], 'date' => today()->toDateString(), 'time' => '08:00',
                'trabajadores' => [$t->id], 'persona' => $t->id, default => 'x',
            };
        }
        $r['condicion_salud'] = $r['medicamentos'] = $r['alcohol_drogas'] = 'No';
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
            'nombre' => 'Nueva', 'nit' => '123', 'clase_riesgo' => 3, 'activo' => 1, 'admin_nombre' => 'Admin', 'admin_email' => 'a@x.test', 'admin_cedula' => '1.234.567',
        ])->assertRedirect(route('empresas.index'));
        $empresa = Empresa::where('nit', '123')->firstOrFail();
        $this->assertSame(count(PlantillasBase::todas()), $empresa->plantillas()->withoutGlobalScopes()->count());
        Notification::assertSentTo(User::where('email', 'a@x.test')->first(), RestablecerClave::class);
        // El administrador SST queda también como trabajador de la empresa.
        $t = User::where('email', 'a@x.test')->first()->trabajador()->withoutGlobalScopes()->first();
        $this->assertSame(['1234567', 'Admin', $empresa->id], [$t->cedula, $t->nombre, $t->empresa_id]);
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
        $this->assertNotSame('J06.9', DB::table('incapacidades')->value('diagnostico')); // cifrado en la base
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

    public function test_administrador_ingresa_con_app_autenticadora_y_un_codigo_no_se_reutiliza(): void
    {
        Notification::fake();
        [, $user] = $this->escenario('admin_sst');
        $codigo = Totp::codigo($user->totp_secret, intdiv(now()->timestamp, 30));

        $this->post(route('login'), ['email' => $user->email, 'password' => 'Clave.12345'])->assertRedirect(route('2fa'));
        Notification::assertNothingSent();
        $this->get(route('2fa'))->assertSee('app autenticadora');
        $this->post(route('2fa'), ['codigo' => $codigo])->assertRedirect(route('inicio'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('inicio'))->assertOk();

        // El mismo código no sirve dos veces, aunque siga en su ventana de 30 segundos.
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => $user->email, 'password' => 'Clave.12345']);
        $this->post(route('2fa'), ['codigo' => $codigo])->assertSessionHasErrors('codigo');
        $this->assertGuest();

        // Sin el celular, el código puede llegar al correo.
        $this->post(route('2fa.reenviar'));
        Notification::assertSentTo($user, CodigoAcceso::class);
    }

    public function test_administrador_sin_app_entra_con_correo_y_debe_configurarla(): void
    {
        Notification::fake();
        [, $user] = $this->escenario('admin_sst');
        $user->forceFill(['totp_secret' => null, 'totp_activado_at' => null])->save();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'Clave.12345'])->assertRedirect(route('2fa'));
        $correo = null;
        Notification::assertSentTo($user, CodigoAcceso::class, function ($n) use (&$correo) {
            $correo = $n->codigo;

            return true;
        });
        $this->post(route('2fa'), ['codigo' => $correo]);
        $this->get(route('inicio'))->assertRedirect(route('seguridad.autenticador'));
        $this->get(route('seguridad.autenticador'))->assertOk()->assertSee('<svg', false);
        $secreto = session('totp_nuevo');
        $this->post(route('seguridad.autenticador'), ['codigo' => Totp::codigo($secreto, intdiv(now()->timestamp, 30)) === '000000' ? '111111' : '000000'])->assertSessionHasErrors('codigo');
        $this->post(route('seguridad.autenticador'), ['codigo' => Totp::codigo($secreto, intdiv(now()->timestamp, 30))])->assertRedirect(route('inicio'));
        $this->assertTrue($user->fresh()->autenticadorActivo());
        $this->assertSame($secreto, $user->fresh()->totp_secret);
        $this->get(route('inicio'))->assertOk();
    }

    public function test_contrasena_filtrada_obliga_a_cambiarla(): void
    {
        [, $user] = $this->escenario();
        $hash = strtoupper(sha1('Clave.12345'));
        Http::swap(new HttpFactory);
        Http::fake(['api.pwnedpasswords.com/range/'.substr($hash, 0, 5) => Http::response(substr($hash, 5).":42\r\n", 200), '*' => Http::response('', 200)]);

        $this->post(route('login'), ['email' => $user->email, 'password' => 'Clave.12345'])->assertRedirect(route('inicio'));
        $this->assertTrue($user->fresh()->debe_cambiar_clave);
        $this->get(route('inicio'))->assertRedirect(route('seguridad.clave'));
        // La nueva tampoco puede estar filtrada.
        $this->put(route('seguridad.clave'), ['actual' => 'Clave.12345', 'password' => 'Clave.12345', 'password_confirmation' => 'Clave.12345'])->assertSessionHasErrors('password');
        $this->put(route('seguridad.clave'), ['actual' => 'Clave.12345', 'password' => 'Otra.Clave.987', 'password_confirmation' => 'Otra.Clave.987'])->assertRedirect(route('inicio'));
        $this->assertFalse($user->fresh()->debe_cambiar_clave);
        $this->get(route('inicio'))->assertOk();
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
        $p = Plantilla::where('clave', 'insp_inspeccion_de_herramientas')->firstOrFail();
        $this->assertSame('registro', $p->definicion['flujo']);

        $this->actingAs($user)->post(route('registros.store', $p->clave), ['r' => ['ubicacion' => 'Bodega', 'item_1' => 'Cumple', 'inspector' => $t->id]])
            ->assertSessionHasNoErrors();
        $r = Registro::firstOrFail();
        $this->actingAs($user)->post(route('registros.firmar', [$r, $r->firmas()->first()]), ['firma' => self::FIRMA]);
        $this->assertSame('enviado', $r->fresh()->estado);
        $this->actingAs($user)->get(route('registros.index', 'inspecciones'))->assertSee('Bodega');
    }

    public function test_registros_y_listados_se_exportan_a_pdf_y_excel(): void
    {
        [, $user, , $moto] = $this->escenario('supervisor');
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), $this->preopMoto($moto, ['silla' => 'Malo', 'silla__obs' => 'Rota']));
        $r = Registro::firstOrFail();

        $pdf = $this->actingAs($user)->get(route('registros.pdf', $r))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $xlsx = $this->actingAs($user)->get(route('registros.excel', $r))->assertOk();
        $this->assertStringStartsWith('PK', $xlsx->streamedContent());
        foreach (['excel', 'pdf'] as $f) {
            $this->actingAs($user)->get(route('registros.exportar', ['preop', $f]))->assertOk();
        }
    }

    public function test_listado_ofrece_pdf_y_excel_por_registro_sin_dejar_de_abrirlo(): void
    {
        [, $user, , $moto] = $this->escenario('supervisor');
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), $this->preopMoto($moto));
        $r = Registro::firstOrFail();

        $this->actingAs($user)->get(route('registros.index', 'preop'))->assertOk()
            ->assertSee(route('registros.show', $r), false)
            ->assertSee(route('registros.pdf', $r), false)
            ->assertSee(route('registros.excel', $r), false);
        $this->actingAs($user)->get(route('preop.elegir'))->assertOk()
            ->assertSee('Ver historial')->assertSee(route('registros.index', 'preop'), false);
    }

    public function test_autoevaluacion_0312_califica_y_crea_plan_de_mejoramiento(): void
    {
        [, $admin] = $this->escenario('admin_sst');
        $this->actingAs($admin)->post(route('estandares.store'), ['anio' => now()->year, 'trabajadores' => 8, 'clase_riesgo' => 4])->assertRedirect();
        $a = Autoevaluacion::firstOrFail();
        $this->assertSame(60, $a->estandares);
        $this->assertSame(60, $a->items()->count());
        $this->actingAs($admin)->get(route('estandares.show', $a))->assertOk()->assertSee('Guardar avance');

        $c = collect(Estandares0312::ITEMS)->keys()->mapWithKeys(fn ($k) => [str_replace('.', '_', $k) => 'cumple'])->all();
        $c['1_1_1'] = 'no_cumple';
        $c['1_1_2'] = 'no_aplica';
        $this->actingAs($admin)->put(route('estandares.update', $a), ['c' => $c])->assertSessionHasErrors('j.1_1_2');
        $this->actingAs($admin)->put(route('estandares.update', $a), ['c' => $c, 'j' => ['1_1_2' => 'No tiene responsabilidades asignables', '1_1_1' => 'Sin designación firmada']])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(99.5, $a->fresh()->puntaje, 0.001);

        $this->actingAs($admin)->post(route('estandares.cerrar', $a))->assertRedirect();
        $this->assertSame('cerrada', $a->fresh()->estado);
        $accion = Accion::sole();
        $this->assertStringContainsString('1.1.1', $accion->descripcion);
        $this->actingAs($admin)->put(route('estandares.update', $a), ['c' => $c])->assertStatus(422);
        foreach (['excel', 'pdf'] as $f) {
            $this->actingAs($admin)->get(route('estandares.exportar', [$a, $f]))->assertOk();
        }

        // Empresa pequeña de riesgo bajo: 7 estándares.
        $this->actingAs($admin)->post(route('estandares.store'), ['anio' => now()->year, 'trabajadores' => 5, 'clase_riesgo' => 1]);
        $this->assertSame(7, Autoevaluacion::latest('id')->first()->items()->count());
    }

    public function test_documento_por_versiones_con_aprobacion_y_lectura_confirmada(): void
    {
        Storage::fake();
        [$empresa, $admin] = $this->escenario('admin_sst');
        $op = User::create(['empresa_id' => $empresa->id, 'name' => 'Luis', 'email' => 'op@x.test', 'rol' => 'operativo', 'password' => 'Clave.12345']);
        $subir = fn () => $this->actingAs($admin)->post(route('documentos.store'), ['codigo' => 'pr-sst-001', 'nombre' => 'Procedimiento de alturas', 'tipo' => 'procedimiento',
            'requiere_lectura' => 1, 'archivo' => UploadedFile::fake()->create('alturas.pdf', 50, 'application/pdf')]);

        $subir()->assertRedirect();
        $v1 = Documento::sole();
        $this->assertSame(['PR-SST-001', 1, 'borrador'], [$v1->codigo, $v1->version, $v1->estado]);
        $this->actingAs($op)->get(route('documentos.show', $v1))->assertForbidden();
        $this->actingAs($op)->post(route('documentos.aprobar', $v1))->assertForbidden();
        $this->actingAs($admin)->post(route('documentos.aprobar', $v1));
        $this->actingAs($op)->get(route('inicio'))->assertSee('por leer');
        $this->actingAs($op)->post(route('documentos.leer', $v1))->assertRedirect();
        $this->actingAs($op)->get(route('inicio'))->assertDontSee('por leer');

        $subir()->assertRedirect();
        $v2 = Documento::where('version', 2)->sole();
        $this->assertSame('vigente', $v1->fresh()->estado);
        $this->actingAs($admin)->post(route('documentos.aprobar', $v2));
        $this->assertSame('obsoleto', $v1->fresh()->estado);
        $this->actingAs($op)->get(route('documentos.descargar', $v1))->assertForbidden();
        $this->actingAs($op)->get(route('documentos.descargar', $v2))->assertOk();
        $this->actingAs($op)->get(route('documentos.index'))->assertSee('Por leer');
        foreach (['excel', 'pdf'] as $f) {
            $this->actingAs($admin)->get(route('documentos.exportar', $f))->assertOk();
            $this->actingAs($admin)->get(route('documentos.lecturas', [$v1, $f]))->assertOk();
        }
    }

    public function test_tip_al_terminar_el_preoperacional_y_recordatorio_de_pausa_quedan_como_evidencia(): void
    {
        Notification::fake();
        [$empresa, $user, , $moto] = $this->escenario();
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), $this->preopMoto($moto))->assertRedirect();
        $entrega = MensajeEntrega::sole();
        $this->assertSame('preop', $entrega->mensaje->momento);
        $this->get(route('inicio'))->assertSee($entrega->mensaje->titulo)->assertSee('Entendido');
        $this->post(route('mensajes.leido', $entrega))->assertRedirect();
        $this->assertNotNull($entrega->fresh()->leido_at);
        $this->get(route('inicio'))->assertDontSee('Entendido');

        // Lunes 10:00: pausa activa para el personal operativo, una sola vez al día.
        $this->travelTo(Carbon::parse('2026-12-07 10:00'));
        $this->artisan('sst:recordatorios')->assertSuccessful();
        $this->artisan('sst:recordatorios')->assertSuccessful();
        $this->assertSame(1, MensajeEntrega::where('origen', 'programado')->where('user_id', $user->id)->count());
        Notification::assertSentTo($user, RecordatorioPausa::class);
        $this->get(route('inicio'))->assertSee('Pausa activa');

        $admin = User::create(['empresa_id' => $empresa->id, 'name' => 'SST', 'email' => 'sst@x.test', 'rol' => 'admin_sst', 'password' => 'Clave.12345']);
        $this->actingAs($admin)->get(route('matrices.index', 'mensajes'))->assertOk()->assertSee('Cero alcohol');
        $this->get(route('mensajes.entregas', ['excel', 'desde' => '2026-12-01']))->assertOk();
        $this->post(route('matrices.store', 'mensajes'), ['tipo' => 'pausa', 'titulo' => 'X', 'texto' => 'Y'])->assertSessionHasErrors('hora');
    }

    public function test_trabajador_reporta_un_peligro_con_fotos_y_sst_lo_pasa_a_la_matriz(): void
    {
        Notification::fake();
        Storage::fake();
        [$empresa, $op] = $this->escenario();
        $admin = User::create(['empresa_id' => $empresa->id, 'name' => 'SST', 'email' => 'sst@x.test', 'rol' => 'admin_sst', 'password' => 'Clave.12345']);
        $this->actingAs($op)->post(route('eventos.store'), ['tipo' => 'condicion', 'ocurrido_at' => now()->subHour()->format('Y-m-d\TH:i'), 'lugar' => 'Bodega',
            'descripcion' => 'Cables sueltos en el piso del pasillo', 'fotos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]])->assertRedirect();
        $e = Evento::sole();
        $this->assertSame(2, $e->archivos()->where('etapa', 'fotos')->count());
        $this->actingAs($admin)->get(route('eventos.show', $e))->assertSee('Registrar en la matriz de peligros');
        $this->get(route('matrices.create', ['peligros', 'descripcion' => $e->descripcion, 'zona' => 'Bodega', 'evento_id' => $e->id]))->assertSee('Cables sueltos', false)->assertSee('name="evento_id"', false);
        $this->post(route('matrices.store', 'peligros'), ['evento_id' => $e->id, 'proceso' => 'Logística', 'actividad' => 'Almacenamiento', 'clasificacion' => Gtc45::CLASIFICACION[0],
            'descripcion' => $e->descripcion, 'zona' => 'Bodega', 'nd' => 2, 'ne' => 3, 'nc' => 25, 'expuestos' => 4])->assertSessionHasNoErrors();
        $this->assertNotNull($e->fresh()->peligro_id);
        $this->actingAs($op)->get(route('eventos.show', $e))->assertSee('Verificado y registrado');
    }

    public function test_matriz_de_formacion_actualiza_alturas_y_consolida_por_trabajador(): void
    {
        [$empresa, $op, $t] = $this->escenario();
        $admin = User::create(['empresa_id' => $empresa->id, 'name' => 'SST', 'email' => 'sst@x.test', 'rol' => 'admin_sst', 'password' => 'Clave.12345']);
        $vence = now()->addYears(2)->toDateString();
        $this->actingAs($admin)->post(route('matrices.store', 'formacion'), ['trabajador_id' => $t->id, 'tipo' => 'alturas_reentrenamiento',
            'fecha' => today()->toDateString(), 'horas' => 20, 'vence' => $vence])->assertSessionHasNoErrors();
        $this->assertSame($vence, $t->fresh()->alturas_certificado_vence->toDateString());
        $this->post(route('matrices.store', 'formacion'), ['trabajador_id' => $t->id, 'tipo' => 'induccion', 'fecha' => today()->toDateString(), 'horas' => 4]);
        $this->get(route('matrices.index', 'formacion'))->assertOk()->assertSee('Reentrenamiento en alturas');
        foreach (['excel', 'pdf'] as $f) {
            $this->get(route('formacion.consolidado', $f))->assertOk();
            $this->get(route('documentos.exportar', $f))->assertOk();
        }
        $this->actingAs($op)->get(route('matrices.index', 'formacion'))->assertForbidden();
        $this->actingAs($op)->get(route('guias'))->assertOk()->assertSee('NTC 1461');
        $this->assertTrue(RequisitoLegal::where('numero', '2365')->exists());
    }

    public function test_matrices_de_peligros_legal_plan_y_acciones(): void
    {
        [$empresa, $admin, $t] = $this->escenario('admin_sst');
        $this->assertSame(count(MatrizLegalBase::NORMAS), RequisitoLegal::count());

        $this->actingAs($admin)->post(route('matrices.store', 'peligros'), ['proceso' => 'Instalaciones', 'actividad' => 'Tendido de fibra', 'rutinaria' => 1,
            'clasificacion' => 'Condiciones de seguridad', 'descripcion' => 'Trabajo en alturas', 'nd' => 6, 'ne' => 3, 'nc' => 100, 'expuestos' => 4])->assertSessionHasNoErrors();
        $p = Peligro::sole();
        $this->assertSame([18, 1800, 'I'], [$p->np(), $p->nr(), $p->nivel()[0]]);
        $this->assertTrue($p->rutinaria);

        $this->actingAs($admin)->post(route('matrices.store', 'plan'), ['anio' => now()->year, 'actividad' => 'Simulacro de evacuación', 'ciclo' => 'H',
            'mes' => 1, 'estado' => 'ejecutada', 'responsable_id' => $t->id])->assertSessionHasErrors('fecha_ejecucion');
        $this->actingAs($admin)->post(route('matrices.store', 'plan'), ['anio' => now()->year, 'actividad' => 'Simulacro de evacuación', 'ciclo' => 'H',
            'mes' => 1, 'estado' => 'ejecutada', 'fecha_ejecucion' => now()->toDateString(), 'estandar' => '5.1.1'])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('matrices.store', 'acciones'), ['origen' => 'inspeccion', 'tipo' => 'correctiva', 'descripcion' => 'Cambiar extintor', 'estado' => 'abierta']);
        $acc = Accion::sole();
        $this->actingAs($admin)->put(route('matrices.update', ['acciones', $acc->id]), ['origen' => 'inspeccion', 'tipo' => 'correctiva', 'descripcion' => 'Cambiar extintor', 'estado' => 'cerrada'])
            ->assertSessionHasErrors('cierre');
        $this->actingAs($admin)->put(route('matrices.update', ['acciones', $acc->id]), ['origen' => 'inspeccion', 'tipo' => 'correctiva', 'descripcion' => 'Cambiar extintor', 'estado' => 'cerrada', 'cierre' => 'Cambiado']);
        $this->assertNotNull($acc->fresh()->cerrada_at);

        foreach (Matrices::TIPOS as $tipo) {
            $this->actingAs($admin)->get(route('matrices.index', $tipo))->assertOk();
            foreach (['excel', 'pdf'] as $f) {
                $this->actingAs($admin)->get(route('matrices.exportar', [$tipo, $f]))->assertOk();
            }
        }
        $this->actingAs($admin)->get(route('sistema'))->assertOk()->assertSee('1 riesgos no aceptables');
    }

    public function test_gerencia_consulta_el_sistema_y_operativo_no(): void
    {
        [$empresa, $op] = $this->escenario('operativo');
        $ger = User::create(['empresa_id' => $empresa->id, 'name' => 'Gerente', 'email' => 'g@x.test', 'rol' => 'gerencia', 'password' => 'Clave.12345']);
        $this->actingAs($ger)->get(route('sistema'))->assertOk();
        $this->actingAs($ger)->get(route('matrices.index', 'peligros'))->assertOk()->assertDontSee('+ Peligro');
        $this->actingAs($ger)->post(route('matrices.store', 'peligros'), [])->assertForbidden();
        $this->actingAs($op)->get(route('sistema'))->assertForbidden();
        $this->actingAs($op)->get(route('matrices.index', 'legal'))->assertForbidden();
        foreach (['trabajadores', 'vehiculos', 'ausentismo'] as $l) {
            foreach (['excel', 'pdf'] as $f) {
                $this->actingAs($ger)->get(route("exportar.$l", $f))->assertOk();
            }
        }
    }

    public function test_accidente_se_reporta_investiga_y_cierra_con_sus_acciones(): void
    {
        Notification::fake();
        [$empresa, $op, $t] = $this->escenario('operativo');
        $admin = User::create(['empresa_id' => $empresa->id, 'name' => 'Laura SST', 'email' => 'sst@x.test', 'rol' => 'admin_sst', 'password' => 'Clave.12345']);
        $otro = User::create(['empresa_id' => $empresa->id, 'name' => 'Otro', 'email' => 'otro@x.test', 'rol' => 'operativo', 'password' => 'Clave.12345']);
        $t2 = (new Trabajador(['cedula' => '777', 'nombre' => 'Jefe', 'activo' => true]))->forceFill(['empresa_id' => $empresa->id]);
        $t2->save();

        $this->actingAs($op)->post(route('eventos.store'), ['tipo' => 'accidente', 'ocurrido_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'lugar' => 'Poste calle 10', 'descripcion' => 'Resbaló de la escalera'])->assertSessionHasErrors('trabajador_id');
        $this->actingAs($op)->post(route('eventos.store'), ['tipo' => 'accidente', 'ocurrido_at' => now()->subHour()->format('Y-m-d\TH:i'), 'trabajador_id' => $t->id,
            'lugar' => 'Poste calle 10', 'descripcion' => 'Resbaló de la escalera', 'lesion' => 'Esguince', 'parte_cuerpo' => 'Tobillo'])->assertRedirect();
        $e = Evento::sole();
        Notification::assertSentTo($admin, EventoReportado::class);
        $this->actingAs($otro)->get(route('eventos.show', $e))->assertForbidden();
        $this->actingAs($op)->put(route('eventos.furat', $e), ['furat_radicado' => '1', 'furat_at' => today()->toDateString()])->assertForbidden();

        $this->actingAs($admin)->post(route('eventos.cerrar', $e))->assertSessionHas('error');
        $this->actingAs($admin)->put(route('eventos.furat', $e), ['furat_radicado' => 'ARL-123', 'furat_at' => today()->toDateString()])->assertSessionHasNoErrors();
        $inv = ['equipo' => [$t->id], 'causas_inmediatas' => 'Escalera sin amarre', 'causas_basicas' => 'Falta de supervisión', 'conclusiones' => 'Reforzar el procedimiento', 'dias_incapacidad' => 3];
        $this->actingAs($admin)->put(route('eventos.investigar', $e), $inv)->assertSessionHasErrors('equipo');
        $this->actingAs($admin)->put(route('eventos.investigar', $e), ['equipo' => [$t->id, $t2->id]] + $inv)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('eventos.accion', $e), ['descripcion' => 'Amarrar la escalera siempre', 'tipo' => 'correctiva', 'fecha_limite' => today()->addWeek()->toDateString()]);
        $accion = Accion::sole();
        $this->actingAs($admin)->post(route('eventos.cerrar', $e))->assertSessionHas('error');
        $this->actingAs($admin)->put(route('matrices.update', ['acciones', $accion->id]), ['origen' => 'accidente', 'tipo' => 'correctiva',
            'descripcion' => $accion->descripcion, 'estado' => 'cerrada', 'cierre' => 'Se capacitó y se verificó en campo']);
        // Sin la carpeta completa (10 etapas) no se cierra.
        $this->actingAs($admin)->post(route('eventos.cerrar', $e))->assertSessionHas('error');
        Storage::fake();
        $pdf = fn ($n) => UploadedFile::fake()->create("$n.pdf", 20, 'application/pdf');
        $this->actingAs($admin)->put(route('eventos.carpeta', $e), ['version_implicado' => 'Subí sin amarrar la escalera', 'eps_reportado_at' => today()->toDateString(),
            'leccion' => 'Amarra siempre la escalera antes de subir', 'preventivos' => 'Inspección de escaleras mensual', 'arl_cierre_at' => today()->toDateString(),
            'soportes' => ['furat_firmado' => [$pdf('furat')], 'incapacidad' => [$pdf('incapacidad')], 'fotos' => [UploadedFile::fake()->image('lugar.jpg')]]])->assertSessionHasNoErrors();
        $this->assertSame([], $e->fresh()->carpetaFaltante());
        $foto = $e->archivos()->where('etapa', 'fotos')->sole();
        $this->actingAs($otro)->get(route('eventos.archivo', [$e, $foto]))->assertForbidden();
        $this->actingAs($admin)->get(route('eventos.archivo', [$e, $foto]))->assertOk();
        $this->actingAs($admin)->post(route('eventos.divulgar', $e));
        $this->assertSame('Amarra siempre la escalera antes de subir', Mensaje::where('titulo', 'Lección aprendida')->sole()->texto);
        $this->actingAs($admin)->post(route('eventos.cerrar', $e))->assertSessionHas('ok');
        $this->assertSame('cerrado', $e->fresh()->estado);
        $this->assertSame(3, $e->fresh()->dias_incapacidad);
        foreach (['excel', 'pdf'] as $f) {
            $this->actingAs($admin)->get(route('eventos.informe', [$e, $f]))->assertOk();
            $this->actingAs($admin)->get(route('eventos.exportar', $f))->assertOk();
        }
    }

    public function test_evaluacion_medica_actualiza_vencimiento_y_cifra_restricciones(): void
    {
        [$empresa, $op, $t] = $this->escenario('operativo');
        $gh = User::create(['empresa_id' => $empresa->id, 'name' => 'GH', 'email' => 'gh@x.test', 'rol' => 'gestion_humana', 'password' => 'Clave.12345']);
        $datos = ['trabajador_id' => $t->id, 'tipo' => 'periodico', 'fecha' => today()->toDateString(), 'concepto' => 'apto_restricciones', 'proximo' => today()->addYear()->toDateString()];
        $this->actingAs($gh)->post(route('examenes.store'), $datos)->assertSessionHasErrors('restricciones');
        $this->actingAs($gh)->post(route('examenes.store'), $datos + ['restricciones' => 'No levantar más de 15 kg'])->assertSessionHasNoErrors();
        $this->assertSame(today()->addYear()->toDateString(), $t->fresh()->examen_medico_vence->toDateString());
        $this->assertStringNotContainsString('15 kg', DB::table('examenes')->value('restricciones'));
        $this->actingAs($gh)->get(route('examenes.index'))->assertOk()->assertSee('No levantar más de 15 kg');
        $this->actingAs($op)->get(route('examenes.index'))->assertForbidden();
        $this->actingAs($gh)->get(route('examenes.exportar', 'excel'))->assertOk();
    }

    public function test_queja_de_convivencia_solo_la_ve_el_comite(): void
    {
        [$empresa, $op] = $this->escenario('operativo');
        $admin = User::create(['empresa_id' => $empresa->id, 'name' => 'SST', 'email' => 'sst@x.test', 'rol' => 'admin_sst', 'password' => 'Clave.12345']);
        $miembro = User::create(['empresa_id' => $empresa->id, 'name' => 'Comité', 'email' => 'cc@x.test', 'rol' => 'operativo', 'password' => 'Clave.12345']);
        $tm = (new Trabajador(['cedula' => '888', 'nombre' => 'Comité', 'activo' => true]))->forceFill(['empresa_id' => $empresa->id, 'user_id' => $miembro->id]);
        $tm->save();
        $this->actingAs($admin)->post(route('matrices.store', 'comites'), ['comite' => 'convivencia', 'trabajador_id' => $tm->id, 'rol' => 'presidente',
            'representa' => 'trabajadores', 'principal' => 1, 'desde' => today()->toDateString()])->assertSessionHasNoErrors();

        $this->actingAs($op)->post(route('quejas.store'), ['involucrados' => 'Jefe de cuadrilla', 'descripcion' => 'Gritos frecuentes'])->assertRedirect();
        $q = Queja::sole();
        $this->assertSame($op->id, $q->user_id);
        $this->assertStringNotContainsString('Gritos', DB::table('quejas')->value('descripcion'));
        $this->actingAs($admin)->get(route('quejas.index'))->assertForbidden();
        $this->actingAs($miembro)->get(route('quejas.index'))->assertOk()->assertSee('Gritos frecuentes');
        $this->actingAs($miembro)->put(route('quejas.update', $q), ['estado' => 'cerrada'])->assertSessionHasErrors('seguimiento');
        $this->actingAs($miembro)->put(route('quejas.update', $q), ['estado' => 'cerrada', 'seguimiento' => 'Conciliado'])->assertSessionHasNoErrors();
        $this->assertNotNull($q->fresh()->cerrada_at);
    }

    public function test_vigilancia_es_privada_y_psicosocial_calcula_la_proxima_aplicacion(): void
    {
        Storage::fake();
        [$empresa, $admin, $t] = $this->escenario('admin_sst');
        $ger = User::create(['empresa_id' => $empresa->id, 'name' => 'Gerente', 'email' => 'g@x.test', 'rol' => 'gerencia', 'password' => 'Clave.12345']);

        $this->actingAs($admin)->post(route('matrices.store', 'vigilancia'), ['programa' => 'osteomuscular', 'trabajador_id' => $t->id, 'clasificacion' => 'confirmado',
            'diagnostico' => 'Síndrome de manguito rotador', 'ingreso' => today()->toDateString(), 'estado' => 'activo'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('manguito', DB::table('casos_vigilancia')->value('diagnostico'));
        $this->actingAs($admin)->get(route('matrices.index', 'vigilancia'))->assertOk();
        $this->actingAs($ger)->get(route('matrices.index', 'vigilancia'))->assertForbidden();
        $this->actingAs($ger)->get(route('matrices.exportar', ['vigilancia', 'excel']))->assertForbidden();

        $base = ['fecha' => '2026-03-01', 'entidad' => 'ARL SURA', 'profesional' => 'Psicóloga especialista', 'poblacion' => 40, 'evaluados' => 36,
            'intra_a' => 'medio', 'intra_b' => 'bajo', 'extralaboral' => 'bajo', 'estres' => 'medio',
            'informe_path' => UploadedFile::fake()->create('informe.pdf', 30, 'application/pdf')];
        $this->actingAs($admin)->post(route('matrices.store', 'psicosocial'), $base)->assertSessionHasNoErrors();
        $a = AplicacionPsicosocial::sole();
        $this->assertSame('2028-03-01', $a->proxima->toDateString());
        $this->assertNotNull($a->informe_path);
        $this->actingAs($ger)->get(route('matrices.archivo', ['psicosocial', $a->id, 'informe_path']))->assertOk();
        $this->actingAs($admin)->put(route('matrices.update', ['psicosocial', $a->id]), ['intra_b' => 'muy_alto'] + array_diff_key($base, ['informe_path' => 1]));
        $this->assertSame('2027-03-01', $a->fresh()->proxima->toDateString());
        $this->assertNotNull($a->fresh()->informe_path);
        $this->actingAs($ger)->get(route('sistema'))->assertOk()->assertSee('Riesgo psicosocial')->assertDontSee('Vigilancia epidemiológica');
    }

    public function test_gerencia_ve_los_indicadores_0312_calculados_solos_y_la_revision(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-06-15 09:00'));
        [$empresa, $admin, $t] = $this->escenario('admin_sst');
        $ger = User::create(['empresa_id' => $empresa->id, 'name' => 'Gerente', 'email' => 'g@x.test', 'rol' => 'gerencia', 'password' => 'Clave.12345']);
        $evento = new Evento(['tipo' => 'accidente', 'ocurrido_at' => '2026-05-10 10:00', 'trabajador_id' => $t->id, 'lugar' => 'Calle', 'descripcion' => 'Golpe', 'reportado_por' => $admin->id]);
        $evento->forceFill(['empresa_id' => $empresa->id])->save();
        foreach ([['accidente_trabajo', '2026-05-10', '2026-05-14'], ['enfermedad_general', '2026-05-20', '2026-05-21'], ['licencia_maternidad', '2026-05-01', '2026-05-31']] as [$origen, $desde, $hasta]) {
            (new Incapacidad(['trabajador_id' => $t->id, 'origen' => $origen, 'desde' => $desde, 'hasta' => $hasta, 'dias' => 1, 'registrado_por' => $admin->id]))
                ->forceFill(['empresa_id' => $empresa->id])->save();
        }

        $this->actingAs($ger)->get(route('inicio'))->assertOk()->assertSee('Indicadores del SG-SST');
        $this->actingAs($ger)->get(route('indicadores.index'))->assertOk()->assertSee('Frecuencia de accidentalidad');
        // Mayo ya cerró: quedó guardado. Junio (en curso) se calcula sin guardar.
        $this->assertSame(5, Indicador::count());
        $mayo = Indicador::where('mes', 5)->sole();
        $this->assertSame([5, 1, 1, 5, 7, 26], [$mayo->mes, $mayo->trabajadores, $mayo->accidentes, $mayo->dias_perdidos, $mayo->dias_ausencia, $mayo->dias_programados]);
        $v = Indicadores::valores(collect([5 => $mayo]));
        $this->assertSame([100.0, 500.0, 0.0, 26.92], [$v['frecuencia'], $v['severidad'], $v['mortalidad'], $v['ausentismo']]);

        // El comando mensual guarda el mes anterior de cada empresa; recalcular toma datos registrados tarde.
        $evento->update(['dias_cargados' => 300]);
        $this->artisan('sst:indicadores')->assertSuccessful();
        $this->assertSame(305, $mayo->fresh()->dias_perdidos);
        $this->actingAs($ger)->post(route('indicadores.recalcular'), ['anio' => 2026, 'mes' => 5])->assertForbidden();
        $this->actingAs($admin)->post(route('indicadores.recalcular'), ['anio' => 2026, 'mes' => 6])->assertStatus(422);
        foreach (['excel', 'pdf'] as $formato) {
            $this->actingAs($ger)->get(route('indicadores.exportar', $formato))->assertOk();
            $this->actingAs($ger)->get(route('revision.exportar', $formato))->assertOk();
        }

        // Auditoría con hallazgo como acción, y revisión por la dirección que firma la gerencia.
        $this->actingAs($admin)->post(route('matrices.store', 'auditorias'), ['anio' => 2026, 'fecha' => '2026-06-01', 'auditor' => 'Auditor', 'alcance' => 'Res. 0312', 'copasst' => 1])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('matrices.edit', ['auditorias', Auditoria::sole()->id]))->assertSee('Registrar un hallazgo como acción');
        $this->actingAs($ger)->get(route('revision.index'))->assertOk()->assertSee('Auditoría interna')->assertSee('Registrar el acta');
        $this->actingAs($ger)->get(route('registros.create', 'revision_direccion'))->assertOk();
        $op = User::create(['empresa_id' => $empresa->id, 'name' => 'Op', 'email' => 'o@x.test', 'rol' => 'operativo', 'password' => 'Clave.12345']);
        $this->actingAs($op)->get(route('indicadores.index'))->assertForbidden();
    }

    public function test_requisitos_del_analisis_que_faltaban(): void
    {
        [$empresa, $admin, $t, $moto] = $this->escenario('admin_sst');

        // Autorización de datos en el primer ingreso.
        $nuevo = User::create(['empresa_id' => $empresa->id, 'name' => 'Nuevo', 'email' => 'n@x.test', 'rol' => 'operativo', 'password' => 'Clave.12345']);
        $nuevo->forceFill(['datos_aceptados_at' => null])->save();
        $this->actingAs($nuevo)->get(route('inicio'))->assertRedirect(route('autorizacion'));
        $this->actingAs($nuevo)->post(route('autorizacion'))->assertSessionHasErrors('acepto');
        $this->actingAs($nuevo)->post(route('autorizacion'), ['acepto' => '1'])->assertRedirect(route('inicio'));
        $this->assertNotNull($nuevo->fresh()->datos_aceptados_at);

        // Formatos nuevos disponibles para la empresa.
        foreach (['sociodemografica', 'gestion_cambio', 'vulnerabilidad', 'plan_rescate', 'rendicion_cuentas'] as $clave) {
            $this->actingAs($admin)->get(route('registros.create', $clave))->assertOk();
        }
        foreach (['sociodemografica', 'cambios', 'emergencias', 'rescate', 'rendicion'] as $lista) {
            $this->actingAs($admin)->get(route('registros.index', $lista))->assertOk();
        }
        $this->actingAs($admin)->get(route('registros.exportar', ['sociodemografica', 'excel']))->assertOk();

        // Responsable del SG-SST y mantenimiento de vehículos.
        $this->actingAs($admin)->post(route('matrices.store', 'responsables'), ['trabajador_id' => $t->id, 'formacion' => 'profesional', 'licencia' => 'L-1',
            'licencia_vence' => now()->addYear()->toDateString(), 'curso_50h' => now()->subYear()->toDateString(), 'estado' => 'activo'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('matrices.store', 'mantenimientos'), ['anio' => now()->year, 'vehiculo_id' => $moto->id, 'fecha' => today()->toDateString(),
            'tipo' => 'preventivo', 'descripcion' => 'Cambio de aceite'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('sistema'))->assertOk()->assertSee('Responsable del SG-SST')->assertSee('Ana');

        // Bitácora: cada empresa ve solo la suya.
        [, $otro] = $this->escenario('admin_sst', '2');
        $this->actingAs($admin)->get(route('bitacora'))->assertOk()->assertSee('datos autorizados');
        $this->actingAs($otro)->get(route('bitacora'))->assertOk()->assertDontSee('datos autorizados');
        $this->actingAs($admin)->get(route('bitacora.exportar', 'pdf'))->assertOk();
    }

    public function test_pesv_nivel_pasos_indicadores_y_reporte_de_autogestion(): void
    {
        // Nivel según la tabla 1 de la Res. 40595: el más alto entre flota y conductores.
        $this->assertNull(Pesv::nivel(2, 10, 1));
        $this->assertSame('B', Pesv::nivel(2, 4, 3));
        $this->assertSame('E', Pesv::nivel(2, 60, 10));
        $this->assertSame('E', Pesv::nivel(1, 25, 5));
        $this->assertSame('A', Pesv::nivel(2, 20, 120));

        $this->travelTo(now()->setDate(2026, 5, 20)->setTime(9, 0));
        [$empresa, $admin, $t, $moto] = $this->escenario('admin_sst');
        [$gerente] = $this->persona($empresa, 'gerencia', '1');
        [$operario] = $this->persona($empresa, 'operativo', '2');

        // Dos preoperacionales: 500 km recorridos en el segundo trimestre.
        $this->actingAs($admin)->post(route('registros.store', 'preop_moto'), $this->preopMoto($moto))->assertSessionHasNoErrors();
        $this->travelTo(now()->addDay());
        $this->actingAs($admin)->post(route('registros.store', 'preop_moto'), ['kilometraje' => 1600] + $this->preopMoto($moto))->assertSessionHasNoErrors();

        // Siniestro vial: exige desplazamiento y nivel de pérdida.
        $evento = ['tipo' => 'accidente', 'ocurrido_at' => now()->subHour()->format('Y-m-d\TH:i'), 'trabajador_id' => $t->id, 'lugar' => 'Vía', 'descripcion' => 'Caída en moto', 'vial' => '1'];
        $this->actingAs($admin)->post(route('eventos.store'), $evento)->assertSessionHasErrors(['ambito', 'perdida']);
        $this->actingAs($admin)->post(route('eventos.store'), $evento + ['ambito' => 'laboral', 'perdida' => 'leve', 'vehiculo_id' => $moto->id])->assertSessionHasNoErrors();
        $this->assertSame($moto->id, Evento::sole()->vehiculo_id);

        // Plan del PESV separado del plan del SG-SST, y la operación del mes.
        $plan = ['anio' => 2026, 'ciclo' => 'H', 'estandar' => '10', 'formacion' => '1'];
        $this->actingAs($admin)->post(route('matrices.store', 'plan_pesv'), $plan + ['actividad' => 'Manejo defensivo', 'mes' => 4, 'estado' => 'ejecutada', 'fecha_ejecucion' => '2026-04-10'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('matrices.store', 'plan_pesv'), $plan + ['actividad' => 'Curso de primer respondiente', 'mes' => 5, 'estado' => 'programada'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('matrices.index', 'plan'))->assertDontSee('Manejo defensivo');
        $this->actingAs($admin)->get(route('matrices.index', 'plan_pesv'))->assertSee('Manejo defensivo');
        $op = ['anio' => 2026, 'mes' => 4, 'dias_conductor' => 20, 'excesos_jornada' => 1, 'dias_vehiculo' => 20];
        $this->actingAs($admin)->post(route('matrices.store', 'operacion_vial'), $op)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('matrices.store', 'operacion_vial'), $op)->assertSessionHasErrors('mes');

        $ind = collect(Pesv::indicadores(2026))->keyBy('nombre');
        $this->assertSame(2000.0, $ind['Tasa de siniestros viales: Con heridos leves (hasta 30 días)']['trimestres'][2]);
        $this->assertNull($ind['Tasa de siniestros viales: Con heridos leves (hasta 30 días)']['trimestres'][3]);
        $this->assertSame(50.0, $ind['Cumplimiento del plan de formación en seguridad vial']['anio']);
        $this->assertSame(5.0, $ind['Exceso de jornada laboral de conductores (%EJLC)']['trimestres'][2]);
        $this->assertSame(10.0, $ind['Inspecciones diarias preoperacionales (IDP)']['trimestres'][2]);

        // Evaluación de los pasos: lo que no aplica se justifica.
        $this->actingAs($admin)->post(route('pesv.guardar'), ['anio' => 2026, 'pasos' => [3 => ['estado' => 'no_aplica']]])->assertSessionHasErrors('pasos.3.justificacion');
        $pasos = collect(range(1, 24))->filter(fn ($n) => Pesv::aplica($n, null))->values()
            ->mapWithKeys(fn ($n, $i) => [$n => ['estado' => $i < 9 ? 'cumple' : 'no_cumple']])->all();
        $this->actingAs($admin)->post(route('pesv.guardar'), ['anio' => 2026, 'pasos' => $pasos])->assertSessionHasNoErrors();
        $this->actingAs($gerente)->get(route('pesv.index'))->assertOk()->assertSee('50%')->assertSee('Designar al líder del PESV');
        $this->actingAs($operario)->get(route('pesv.index'))->assertForbidden();
        $this->actingAs($gerente)->post(route('pesv.guardar'), ['anio' => 2026, 'pasos' => $pasos])->assertForbidden();

        // Reporte de autogestión y diagnóstico, en Excel y PDF.
        $this->actingAs($gerente)->get(route('pesv.exportar', 'excel'))->assertOk();
        $this->actingAs($gerente)->get(route('pesv.exportar', 'pdf'))->assertOk();

        // Formatos del PESV y opciones nuevas en los existentes.
        $this->actingAs($admin)->get(route('registros.create', 'acta_comite'))->assertSee('Comité de seguridad vial');
        $this->actingAs($admin)->get(route('registros.create', 'simulacro'))->assertSee('Siniestro vial');
        foreach (['desplazamiento', 'insp_vias'] as $clave) {
            $this->actingAs($admin)->get(route('registros.create', $clave))->assertOk();
        }
        foreach (['riesgos_viales', 'metas_pesv', 'comparendos', 'pruebas_conductor'] as $tipo) {
            $this->actingAs($admin)->get(route('matrices.create', $tipo))->assertOk();
        }
    }

    /** Respuestas válidas para un formato: primera opción y el trabajador dado en las personas. */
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

    public function test_ats_desde_el_permiso_trae_datos_y_firmas_y_alcohol_bloquea(): void
    {
        Storage::fake();
        [, $user, $t] = $this->escenario('supervisor');
        $permiso = $this->llenar(PlantillasBase::alturas(), $t);
        $permiso['herramientas'] = ['Taladro', 'OTDR'];
        $this->actingAs($user)->post(route('registros.store', 'alturas'), ['r' => $permiso])->assertSessionHasNoErrors();
        $p = Registro::firstOrFail();
        $f = $p->firmas()->where('rol', 'Trabajador autorizado')->firstOrFail();
        $this->actingAs($user)->post(route('registros.firmar', [$p, $f]), ['firma' => self::FIRMA])->assertSessionHasNoErrors();

        // El ATS se arma con lo del permiso: las secciones completas quedan cerradas.
        $this->actingAs($user)->get(route('registros.create', ['clave' => 'ats', 'desde' => $p->id]))
            ->assertOk()->assertSee('Trajimos los datos del Permiso de trabajo seguro en alturas No. '.$p->id)->assertSee('✓ Completo');
        $ats = $this->llenar(PlantillasBase::ats(), $t);
        unset($ats['herramientas']);
        $this->actingAs($user)->post(route('registros.store', 'ats'), ['r' => $ats + ['herramientas' => ['Taladro', 'OTDR']], 'desde' => $p->id])->assertSessionHasNoErrors();
        $a = Registro::where('clave', 'ats')->firstOrFail();
        $this->assertSame($p->id, $a->origen_id);
        $this->assertSame(['Taladro', 'OTDR'], $a->valor('herramientas'));
        // El trabajador ya firmó el permiso: su firma de ejecutor pasa al ATS; las demás quedan pendientes.
        $ejecutor = $a->firmas()->where('rol', 'Ejecutor')->firstOrFail();
        $this->assertNotNull($ejecutor->firmado_at);
        $this->assertSame($f->id, $ejecutor->trasladada_de);
        $this->actingAs($user)->get(route('registros.show', $a))->assertSee('Trasladada del');
        $this->actingAs($user)->get(route('registros.show', $p))->assertSee('Con este se creó el');

        // Alcohol o sustancias en el ATS: crítico, no se puede aprobar.
        $this->actingAs($user)->post(route('registros.store', 'ats'), ['r' => ['alcohol_drogas' => 'Si', 'alcohol_drogas__obs' => 'Aliento alcohólico'] + $ats])->assertSessionHasNoErrors();
        $this->assertSame('no_apto', Registro::where('clave', 'ats')->latest('id')->first()->resultado);
    }

    public function test_preoperacional_con_estado_del_conductor_y_mantenimiento_con_evidencia(): void
    {
        Storage::fake();
        [, $user, , $moto] = $this->escenario();
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), $this->preopMoto($moto, ['mantenimiento' => 'Correctivo']))
            ->assertSessionHasErrors(['r.mant_detalle', 'r.mant_evidencia']);

        $datos = $this->preopMoto($moto, ['mantenimiento' => 'Correctivo', 'mant_detalle' => 'Cambio de pastillas en Taller Uno',
            'mant_evidencia' => [UploadedFile::fake()->image('factura.jpg')]]);
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), $datos)->assertSessionHasNoErrors();
        $r = Registro::firstOrFail();
        $this->assertSame('factura.jpg', $r->valor('mant_evidencia')[0]['nombre']);
        $this->actingAs($user)->get(route('registros.archivo', [$r, 'mant_evidencia', 0]))->assertOk();
        $this->assertSame('correctivo', Mantenimiento::sole()->tipo);

        // Consumo de alcohol o vehículo que no está en condiciones óptimas: no apto.
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), ['kilometraje' => 1200] + $this->preopMoto($moto, ['alcohol' => 'Si', 'alcohol__obs' => 'Anoche']))->assertSessionHasNoErrors();
        $this->assertSame('no_apto', Registro::latest('id')->first()->resultado);
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), ['kilometraje' => 1300] + $this->preopMoto($moto, ['condiciones_optimas' => 'No']))
            ->assertSessionHasErrors('r.condiciones_optimas__obs');
    }

    public function test_tecnico_recibe_epp_inspecciona_lo_suyo_y_confirma_capacitaciones(): void
    {
        [$empresa, $admin, $sst] = $this->escenario('admin_sst');
        [$tecU, $tec] = $this->persona($empresa, 'operativo', '1');
        foreach (['epp', 'capacitacion', 'insp_emergencias'] as $clave) {
            $this->actingAs($tecU)->get(route('registros.create', $clave))->assertForbidden();
        }
        $this->actingAs($tecU)->get(route('registros.create', 'insp_epp'))->assertOk();
        $this->actingAs($tecU)->get(route('registros.index', 'epp'))->assertSee('Mis EPP recibidos');
        $this->actingAs($tecU)->get(route('inicio'))->assertSee('Mis capacitaciones')->assertDontSee('Entrega de EPP');

        // SST programa una capacitación del PESV ligada al plan y convoca al técnico.
        $this->actingAs($admin)->post(route('matrices.store', 'plan_pesv'), ['anio' => now()->year, 'ciclo' => 'H', 'estandar' => '10', 'formacion' => '1',
            'actividad' => 'Manejo defensivo', 'mes' => now()->month, 'estado' => 'programada'])->assertSessionHasNoErrors();
        $act = Actividad::sole();
        $this->actingAs($admin)->get(route('registros.create', 'capacitacion'))->assertSee('PESV · Manejo defensivo');
        $this->actingAs($admin)->post(route('registros.store', 'capacitacion'), ['r' => [
            'categoria' => 'PESV (seguridad vial)', 'actividad_plan' => $act->id, 'tema' => 'Manejo defensivo', 'tipo' => 'Capacitación',
            'fecha' => today()->toDateString(), 'duracion' => 2, 'programados' => 1, 'asistentes' => [$tec->id], 'evaluacion' => 'No', 'facilitador' => $sst->id,
        ]])->assertSessionHasNoErrors();
        $r = Registro::where('clave', 'capacitacion')->sole();
        $this->assertSame('PESV · Manejo defensivo', $r->valor('actividad_plan__txt'));

        // El técnico ve la convocatoria y confirma su asistencia con su firma: queda en su histórico de formación.
        $this->actingAs($tecU)->get(route('inicio'))->assertSee('Confirmar asistencia');
        $this->actingAs($tecU)->post(route('registros.firmar', [$r, $r->firmas()->where('rol', 'Asistente')->sole()]), ['firma' => self::FIRMA])->assertSessionHasNoErrors();
        $this->assertSame(['capacitacion', 'PESV · Manejo defensivo', 2], [Formacion::sole()->tipo, Formacion::sole()->nombre, Formacion::sole()->horas]);
        $this->assertSame('programada', $act->fresh()->estado);
        $this->actingAs($admin)->post(route('registros.firmar', [$r, $r->firmas()->where('rol', 'Facilitador')->sole()]), ['firma' => self::FIRMA]);
        $this->assertSame('ejecutada', $act->fresh()->estado);
        $this->assertTrue($r->fresh()->esFormacionVial());
        $this->actingAs($admin)->get(route('registros.index', ['capacitaciones', 'categoria' => 'SST']))->assertDontSee('No. '.$r->id.' ·');
        $this->actingAs($tecU)->get(route('registros.index', 'capacitaciones'))->assertSee('Mis capacitaciones')->assertSee('No. '.$r->id);
    }

    public function test_perfil_con_foto_y_datos_y_fotos_del_accidente(): void
    {
        Storage::fake();
        [$empresa, $user, $t] = $this->escenario();
        $this->actingAs($user)->put(route('perfil.datos'), ['foto' => UploadedFile::fake()->image('yo.jpg'), 'rh' => 'O+',
            'telefono' => '3001234567', 'contacto_emergencia' => 'Luz', 'telefono_emergencia' => '3110000000'])->assertSessionHasNoErrors();
        $this->assertSame('O+', $user->fresh()->rh);
        $this->assertSame('3001234567', $t->fresh()->telefono);
        $this->actingAs($user)->get(route('perfil.foto', $user))->assertOk();
        $this->actingAs($user)->get(route('inicio'))->assertSee('Mi cuenta')->assertSee('Menú');
        [, $otro] = $this->escenario('operativo', '2');
        $this->actingAs($otro)->get(route('perfil.foto', $user))->assertNotFound();

        // Quien reportó el accidente puede sumar fotos mientras el caso esté abierto.
        $this->actingAs($user)->post(route('eventos.store'), ['tipo' => 'accidente', 'ocurrido_at' => now()->subHour()->format('Y-m-d\TH:i'), 'trabajador_id' => $t->id,
            'lugar' => 'Poste 12', 'descripcion' => 'Corte en la mano'])->assertSessionHasNoErrors();
        $e = Evento::sole();
        $this->actingAs($user)->post(route('eventos.fotos', $e), ['fotos' => [UploadedFile::fake()->image('mano.jpg')]])->assertSessionHasNoErrors();
        $this->actingAs($user)->get(route('eventos.show', $e))->assertSee('Evidencia fotográfica')->assertSee('Foto 1 del reporte');
    }
}
