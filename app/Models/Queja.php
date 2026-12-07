<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Queja de convivencia laboral (Ley 1010 de 2006; Res. 3461 de 2025). Todo el contenido va cifrado. */
class Queja extends Model
{
    use PerteneceAEmpresa;

    public const ESTADOS = ['recibida' => 'Recibida', 'en_tramite' => 'En trámite', 'cerrada' => 'Cerrada'];

    public function tramiteLimite()
    {
        return $this->created_at->copy()->addDays(5);
    }

    public function procedimientoLimite()
    {
        return $this->created_at->copy()->addDays(65);
    }

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['involucrados' => 'encrypted', 'descripcion' => 'encrypted', 'seguimiento' => 'encrypted', 'cerrada_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
