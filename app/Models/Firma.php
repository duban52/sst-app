<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Firma extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['firmado_at' => 'datetime'];

    public function registro()
    {
        return $this->belongsTo(Registro::class);
    }

    public function trabajador()
    {
        return $this->belongsTo(Trabajador::class);
    }

    public function capturador()
    {
        return $this->belongsTo(User::class, 'capturado_por');
    }
}
