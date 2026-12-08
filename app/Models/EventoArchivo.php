<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Soporte de una etapa de la carpeta del evento (fotos, FURAT firmado, incapacidad, reporte a la EPS, cierre ARL…). */
class EventoArchivo extends Model
{
    use PerteneceAEmpresa;

    protected $guarded = ['id'];
}
