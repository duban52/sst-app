<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Evaluación médica ocupacional (Res. 1843 de 2025). Restricciones y recomendaciones son datos de salud: van cifradas. */
class Examen extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $table = 'examenes';

    public const TIPOS = [
        'preingreso' => 'Preingreso', 'periodico' => 'Periódico', 'egreso' => 'Egreso', 'post_incapacidad' => 'Post-incapacidad',
        'retorno' => 'Retorno laboral', 'cambio_ocupacion' => 'Cambio de ocupación', 'seguimiento' => 'Seguimiento', 'alturas' => 'Énfasis en trabajo en alturas',
    ];

    public const CONCEPTOS = ['apto' => 'Apto', 'apto_restricciones' => 'Apto con restricciones', 'aplazado' => 'Aplazado', 'no_apto' => 'No apto'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['fecha' => 'date', 'proximo' => 'date', 'restricciones' => 'encrypted', 'recomendaciones' => 'encrypted'];

    public function trabajador()
    {
        return $this->belongsTo(Trabajador::class)->withTrashed();
    }
}
