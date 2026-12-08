<?php

use App\Models\Empresa;
use App\Support\MatrizLegalBase;
use Illuminate\Database\Migrations\Migration;

/** Suma a la matriz legal de cada empresa: acoso sexual laboral, pausas activas, emergencias y código de colores. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Empresa::all() as $e) {
            MatrizLegalBase::completar($e);
        }
    }

    public function down(): void {}
};
