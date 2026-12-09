<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Navegador en el que el usuario marcó "Confiar en este dispositivo" al ingresar con el segundo factor. */
class DispositivoConfiable extends Model
{
    protected $table = 'dispositivos_confiables';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['redes' => 'array', 'ultimo_uso' => 'datetime', 'vence_en' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
