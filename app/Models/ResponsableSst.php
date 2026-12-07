<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Responsable del diseño y ejecución del SG-SST, con su licencia y cursos (Res. 0312; Res. 4927 de 2016). */
class ResponsableSst extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $table = 'responsables_sst';

    public const FORMACION = ['tecnico' => 'Técnico en SST', 'tecnologo' => 'Tecnólogo en SST', 'profesional' => 'Profesional en SST', 'especialista' => 'Profesional con especialización en SST'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['licencia_vence' => 'date', 'curso_50h' => 'date', 'actualizacion_vence' => 'date', 'designado' => 'date'];

    public function trabajador()
    {
        return $this->belongsTo(Trabajador::class)->withTrashed();
    }
}
