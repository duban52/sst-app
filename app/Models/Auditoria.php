<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Auditoría anual de cumplimiento del SG-SST (Decreto 1072, 2.2.4.6.29). */
class Auditoria extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['fecha' => 'date', 'copasst' => 'boolean'];

    public function acciones()
    {
        return $this->hasMany(Accion::class, 'origen_id')->where('origen', 'auditoria');
    }
}
