<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Formacion extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    public const TIPOS = [
        'induccion' => 'Inducción', 'reinduccion' => 'Reinducción', 'alturas' => 'Curso de trabajo en alturas', 'alturas_reentrenamiento' => 'Reentrenamiento en alturas',
        'coordinador_alturas' => 'Coordinador de trabajo en alturas', 'sgsst_50h' => 'Curso virtual de 50 horas en SG-SST', 'manejo_defensivo' => 'Manejo defensivo',
        'brigada' => 'Formación de brigada de emergencias', 'capacitacion' => 'Capacitación', 'otro' => 'Otro curso o certificado',
    ];

    /** Cursos que habilitan para alturas: su vencimiento actualiza la ficha del trabajador. */
    public const ALTURAS = ['alturas', 'alturas_reentrenamiento', 'coordinador_alturas'];

    protected $table = 'formaciones';

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['fecha' => 'date', 'vence' => 'date'];

    public function trabajador()
    {
        return $this->belongsTo(Trabajador::class)->withTrashed();
    }
}
