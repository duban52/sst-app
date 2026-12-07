<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Registro;
use App\Models\Trabajador;
use App\Models\User;
use App\Models\Vehiculo;
use App\Notifications\RestablecerClave;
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
        $this->assertSame(5, $empresa->plantillas()->withoutGlobalScopes()->count());
        Notification::assertSentTo(User::where('email', 'a@x.test')->first(), RestablecerClave::class);
    }
}
