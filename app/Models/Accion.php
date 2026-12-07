<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Acción correctiva, preventiva o de mejora (Decreto 1072, 2.2.4.6.33). */
class Accion extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $table = 'acciones';

    public const ORIGENES = ['autoevaluacion' => 'Autoevaluación 0312', 'inspeccion' => 'Inspección', 'accidente' => 'Investigación de accidente o incidente',
        'auditoria' => 'Auditoría', 'auditoria_pesv' => 'Auditoría del PESV', 'pesv' => 'Comité de seguridad vial (PESV)', 'revision' => 'Revisión por la dirección', 'copasst' => 'COPASST', 'psicosocial' => 'Riesgo psicosocial', 'vigilancia' => 'Vigilancia epidemiológica', 'otro' => 'Otro'];

    public const TIPOS = ['correctiva' => 'Correctiva', 'preventiva' => 'Preventiva', 'mejora' => 'De mejora'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['fecha_limite' => 'date', 'cerrada_at' => 'datetime'];

    public function responsable()
    {
        return $this->belongsTo(Trabajador::class, 'responsable_id')->withTrashed();
    }
}
