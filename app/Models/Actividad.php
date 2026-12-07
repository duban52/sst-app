<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Actividad del plan anual de trabajo. */
class Actividad extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'actividades';

    public const ESTADOS = ['programada' => 'Programada', 'ejecutada' => 'Ejecutada', 'cancelada' => 'Cancelada'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['fecha_ejecucion' => 'date'];

    public function responsable()
    {
        return $this->belongsTo(Trabajador::class, 'responsable_id')->withTrashed();
    }
}
