<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Plan Estratégico de Seguridad Vial (Res. 40595 de 2022). */
class PruebaConductor extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $table = 'pruebas_conductor';

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['fecha' => 'date'];
    public function trabajador()
    {
        return $this->belongsTo(Trabajador::class)->withTrashed();
    }
}
