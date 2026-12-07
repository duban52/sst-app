<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Plan Estratégico de Seguridad Vial (Res. 40595 de 2022). */
class RiesgoVial extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $table = 'riesgos_viales';

    protected $guarded = ['id', 'empresa_id'];
    /** Nivel de riesgo = exposición (1-3) × probabilidad (1-3): 6 a 9 crítico, 3 a 4 moderado, 1 a 2 bajo (Res. 40595, paso 6). */
    public function nr(): int
    {
        return $this->exposicion * $this->probabilidad;
    }

    public function nivel(): string
    {
        return $this->nr() >= 6 ? "Crítico" : ($this->nr() >= 3 ? "Moderado" : "Bajo");
    }
}
