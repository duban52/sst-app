<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Incapacidad extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $table = 'incapacidades';

    public const ORIGENES = [
        'enfermedad_general' => 'Enfermedad general',
        'accidente_trabajo' => 'Accidente de trabajo',
        'enfermedad_laboral' => 'Enfermedad laboral',
        'accidente_transito' => 'Accidente de tránsito',
        'licencia_maternidad' => 'Licencia de maternidad',
        'licencia_paternidad' => 'Licencia de paternidad',
    ];

    /** Cuentan para el indicador de ausentismo por causa médica (Res. 0312, art. 30). */
    public const CAUSA_MEDICA = ['enfermedad_general', 'accidente_trabajo', 'enfermedad_laboral', 'accidente_transito'];

    protected $guarded = ['id', 'empresa_id'];

    protected $attributes = ['prorroga' => false];

    protected $casts = ['desde' => 'date', 'hasta' => 'date', 'prorroga' => 'boolean', 'diagnostico' => 'encrypted'];

    public function trabajador()
    {
        return $this->belongsTo(Trabajador::class)->withTrashed();
    }

    /** Días de la incapacidad que caen dentro del período. */
    public function diasEntre($inicio, $fin): int
    {
        $a = $this->desde->max($inicio);
        $b = $this->hasta->min($fin);

        return $a->gt($b) ? 0 : (int) $a->diffInDays($b) + 1;
    }
}
