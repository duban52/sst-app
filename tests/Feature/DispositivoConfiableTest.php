<?php

namespace Tests\Feature;

use App\Models\DispositivoConfiable;
use App\Models\Empresa;
use App\Models\User;
use App\Notifications\CodigoAcceso;
use App\Support\Confianza;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class DispositivoConfiableTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol = 'operativo', string $email = 'ana@x.test'): User
    {
        $empresa = Empresa::firstOrCreate(['nit' => '1'], ['nombre' => 'Empresa 1', 'clase_riesgo' => 4]);
        $user = User::create(['empresa_id' => $empresa->id, 'name' => 'Ana', 'email' => $email, 'rol' => $rol, 'password' => 'Clave.12345']);
        $user->forceFill(['dos_factores' => true])->save();

        return $user;
    }

    private function desde(string $ip): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    /** Ingresa con el código del correo; devuelve el token del navegador si se marcó "confiar". */
    private function ingresarConCodigo(User $user, bool $confiar, string $ip = '181.50.1.10'): ?string
    {
        Notification::fake();
        $this->desde($ip)->post(route('login'), ['email' => $user->email, 'password' => 'Clave.12345'])->assertRedirect(route('2fa'));
        $codigo = null;
        Notification::assertSentTo($user, CodigoAcceso::class, function ($n) use (&$codigo) {
            $codigo = $n->codigo;

            return true;
        });
        $r = $this->desde($ip)->post(route('2fa'), ['codigo' => $codigo, 'confiar' => $confiar ? '1' : null])->assertRedirect(route('inicio'));
        $this->assertAuthenticatedAs($user);
        $token = $r->getCookie(Confianza::cookie($user))?->getValue();
        $this->post(route('logout'));

        return $token;
    }

    /** Intenta entrar con la cookie del navegador confiable; true si entró sin pedir código. */
    private function entraSinCodigo(User $user, string $token, string $ip = '181.50.1.10'): bool
    {
        Notification::fake();
        $r = $this->withCookie(Confianza::cookie($user), $token)->desde($ip)
            ->post(route('login'), ['email' => $user->email, 'password' => 'Clave.12345']);
        $entro = $r->headers->get('Location') === route('inicio');
        if ($entro) {
            $this->assertAuthenticatedAs($user);
            Notification::assertNothingSent();
            $this->post(route('logout'));
        } else {
            $r->assertRedirect(route('2fa'));
            $this->assertGuest();
            session()->forget('2fa');
        }

        return $entro;
    }

    public function test_pantalla_del_codigo_ofrece_confiar_en_el_dispositivo(): void
    {
        Notification::fake();
        $user = $this->usuario();
        $this->post(route('login'), ['email' => $user->email, 'password' => 'Clave.12345']);
        $this->get(route('2fa'))->assertOk()->assertSee('Confiar en este dispositivo por 15 días');
    }

    public function test_sin_marcar_la_casilla_se_sigue_pidiendo_el_codigo(): void
    {
        $user = $this->usuario();
        $this->assertNull($this->ingresarConCodigo($user, false));
        $this->assertSame(0, DispositivoConfiable::count());
    }

    public function test_dispositivo_confiable_no_pide_codigo_durante_15_dias(): void
    {
        $user = $this->usuario();
        $token = $this->ingresarConCodigo($user, true);
        $this->assertNotNull($token);
        $disp = DispositivoConfiable::sole();
        $this->assertNotSame($token, $disp->token_hash);
        $this->assertSame(hash('sha256', $token), $disp->token_hash);

        $this->assertTrue($this->entraSinCodigo($user, $token));
        $this->travel(14)->days();
        $this->assertTrue($this->entraSinCodigo($user, $token));
        $this->travel(2)->days();
        $this->assertFalse($this->entraSinCodigo($user, $token));
        $this->assertSame(0, DispositivoConfiable::count());
    }

    public function test_la_contrasena_sigue_siendo_obligatoria(): void
    {
        $user = $this->usuario();
        $token = $this->ingresarConCodigo($user, true);
        $this->withCookie(Confianza::cookie($user), $token)
            ->post(route('login'), ['email' => $user->email, 'password' => 'Otra.12345'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_demasiadas_redes_distintas_vuelven_a_pedir_el_codigo(): void
    {
        $user = $this->usuario();
        $token = $this->ingresarConCodigo($user, true, '181.50.1.10');
        $this->assertTrue($this->entraSinCodigo($user, $token, '181.50.200.7'));   // misma red /16
        $this->assertTrue($this->entraSinCodigo($user, $token, '191.95.3.4'));     // segunda red
        $this->assertTrue($this->entraSinCodigo($user, $token, '2800:e2:1:2::5')); // tercera red
        $this->assertTrue($this->entraSinCodigo($user, $token, '191.95.80.1'));    // ya conocida
        $this->assertFalse($this->entraSinCodigo($user, $token, '200.1.1.1'));     // cuarta red
        $this->assertSame(0, DispositivoConfiable::count());
        $this->assertFalse($this->entraSinCodigo($user, $token, '181.50.1.10'));
    }

    public function test_la_cookie_de_otro_usuario_no_sirve(): void
    {
        $ana = $this->usuario();
        $luis = $this->usuario('operativo', 'luis@x.test');
        $token = $this->ingresarConCodigo($ana, true);
        Notification::fake();
        $this->withCookie(Confianza::cookie($luis), $token)
            ->post(route('login'), ['email' => $luis->email, 'password' => 'Clave.12345'])->assertRedirect(route('2fa'));
        $this->assertGuest();
    }

    public function test_cambiar_la_contrasena_retira_la_confianza(): void
    {
        $user = $this->usuario();
        $token = $this->ingresarConCodigo($user, true);
        $this->actingAs($user->fresh())->put(route('perfil.clave'), ['actual' => 'Clave.12345', 'password' => 'Nueva.Clave.2026', 'password_confirmation' => 'Nueva.Clave.2026'])->assertSessionHasNoErrors();
        $this->assertSame(0, DispositivoConfiable::count());
    }

    public function test_desde_el_perfil_se_retira_la_confianza_en_todos(): void
    {
        $user = $this->usuario();
        $token = $this->ingresarConCodigo($user, true);
        $this->actingAs($user->fresh())->get(route('perfil'))->assertOk()->assertSee('Dispositivos de confianza');
        $this->delete(route('perfil.dispositivos'))->assertSessionHas('ok');
        $this->post(route('logout'));
        $this->assertFalse($this->entraSinCodigo($user, $token));
    }

    public function test_administrador_con_app_autenticadora_tambien_puede_confiar(): void
    {
        Notification::fake();
        $user = User::create(['empresa_id' => Empresa::create(['nombre' => 'E', 'nit' => '9', 'clase_riesgo' => 4])->id,
            'name' => 'Admin', 'email' => 'admin@x.test', 'rol' => 'admin_sst', 'password' => 'Clave.12345']);
        $this->post(route('login'), ['email' => $user->email, 'password' => 'Clave.12345'])->assertRedirect(route('2fa'));
        $r = $this->post(route('2fa'), ['codigo' => Totp::codigo($user->totp_secret, intdiv(now()->timestamp, 30)), 'confiar' => '1'])->assertRedirect(route('inicio'));
        $token = $r->getCookie(Confianza::cookie($user))->getValue();
        $this->post(route('logout'));
        $this->assertTrue($this->entraSinCodigo($user, $token, '127.0.0.1'));
    }

    public function test_redes_por_ip(): void
    {
        $this->assertSame('181.50.0.0/16', Confianza::red('181.50.33.4'));
        $this->assertSame(Confianza::red('2800:e2:1:2::5'), Confianza::red('2800:e2:1:ffff::1'));
        $this->assertNotSame(Confianza::red('2800:e2:1::1'), Confianza::red('2800:e2:2::1'));
    }
}
