<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Trabajador incluido en un programa de vigilancia epidemiológica (Decreto 1072, 2.2.4.6.24; Res. 0312, ítem 3.1.9). */
class CasoVigilancia extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $table = 'casos_vigilancia';

    public const PROGRAMAS = ['osteomuscular' => 'Desórdenes musculoesqueléticos', 'psicosocial' => 'Riesgo psicosocial', 'auditivo' => 'Conservación auditiva',
        'cardiovascular' => 'Riesgo cardiovascular', 'respiratorio' => 'Protección respiratoria', 'visual' => 'Conservación visual', 'otro' => 'Otro'];

    public const CLASIFICACION = ['expuesto' => 'Expuesto sin síntomas', 'sintomatico' => 'Sintomático o caso sospechoso', 'confirmado' => 'Caso confirmado'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['ingreso' => 'date', 'proximo_control' => 'date',
        'diagnostico' => 'encrypted', 'recomendaciones' => 'encrypted', 'seguimiento' => 'encrypted'];

    public function trabajador()
    {
        return $this->belongsTo(Trabajador::class)->withTrashed();
    }
}
