<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Brigadista extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    public const FUNCIONES = ['coordinador' => 'Coordinador de emergencias', 'primeros_auxilios' => 'Primeros auxilios',
        'contra_incendio' => 'Control de incendios', 'evacuacion' => 'Evacuación y rescate', 'integral' => 'Brigada integral'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['curso_fecha' => 'date', 'curso_vence' => 'date'];

    public function trabajador()
    {
        return $this->belongsTo(Trabajador::class)->withTrashed();
    }
}
