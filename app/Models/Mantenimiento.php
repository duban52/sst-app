<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Mantenimiento preventivo o correctivo de un vehículo (plan de seguridad vial). */
class Mantenimiento extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['fecha' => 'date', 'proxima_fecha' => 'date'];
}
