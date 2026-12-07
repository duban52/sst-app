<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Los usuarios de prueba ya aceptaron la autorización de datos, salvo en la prueba que la verifica.
        User::creating(function ($u) {
            $u->datos_aceptados_at ??= now();
            // Los administradores ya tienen la app autenticadora, salvo en las pruebas que la configuran.
            if (in_array($u->rol, User::ROLES_AUTENTICADOR, true) && ! $u->totp_secret) {
                $u->totp_secret = 'JBSWY3DPEHPK3PXP';
                $u->totp_activado_at = now();
            }
        });
        // Have I Been Pwned sin red: ninguna contraseña aparece filtrada, salvo en la prueba que lo simula.
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);
        Http::preventStrayRequests();
    }
}