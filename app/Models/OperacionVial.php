<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Plan Estratégico de Seguridad Vial (Res. 40595 de 2022). */
class OperacionVial extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'operacion_vial';

    protected $guarded = ['id', 'empresa_id'];
}
