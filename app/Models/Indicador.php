<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Datos de un mes para los indicadores mínimos del SG-SST (Res. 0312, art. 30). */
class Indicador extends Model
{
    use PerteneceAEmpresa;

    protected $table = 'indicadores';

    protected $guarded = ['id', 'empresa_id'];
}
