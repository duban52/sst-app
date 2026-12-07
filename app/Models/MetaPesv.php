<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Plan Estratégico de Seguridad Vial (Res. 40595 de 2022). */
class MetaPesv extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $table = 'metas_pesv';

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['alcanzada' => 'boolean'];
}
