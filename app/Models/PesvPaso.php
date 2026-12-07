<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Plan Estratégico de Seguridad Vial (Res. 40595 de 2022). */
class PesvPaso extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'pesv_pasos';

    protected $guarded = ['id', 'empresa_id'];
}
