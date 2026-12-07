<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class RequisitoLegal extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $table = 'requisitos_legales';

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['fecha_verificacion' => 'date'];
}
