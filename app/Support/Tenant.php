<?php

namespace App\Support;

class Tenant
{
    /** Empresa activa: la del usuario, o la elegida por el superadministrador. */
    public static function id(): ?int
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        return $user->empresa_id ?? session('empresa_id');
    }
}
