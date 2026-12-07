<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Los usuarios de prueba ya aceptaron la autorización de datos, salvo en la prueba que la verifica.
        User::creating(fn ($u) => $u->datos_aceptados_at ??= now());
    }
}