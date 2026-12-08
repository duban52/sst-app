<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Evidencia de divulgación: a quién le llegó cada mensaje y cuándo lo confirmó. */
class MensajeEntrega extends Model
{
    use PerteneceAEmpresa;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['entregado_at' => 'datetime', 'leido_at' => 'datetime'];

    public function mensaje()
    {
        return $this->belongsTo(Mensaje::class)->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
