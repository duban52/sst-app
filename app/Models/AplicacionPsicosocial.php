<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Aplicación de la batería de riesgo psicosocial con sus resultados consolidados (Res. 2764 de 2022). */
class AplicacionPsicosocial extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $table = 'aplicaciones_psicosociales';

    public const NIVELES = ['sin_riesgo' => 'Sin riesgo o despreciable', 'bajo' => 'Bajo', 'medio' => 'Medio', 'alto' => 'Alto', 'muy_alto' => 'Muy alto'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['fecha' => 'date', 'proxima' => 'date'];

    /** Art. 3: anual si la forma A o la B da riesgo alto o muy alto; si no, cada dos años. */
    public function calcularProxima(): void
    {
        $alto = array_intersect([$this->intra_a, $this->intra_b], ['alto', 'muy_alto']);
        $this->proxima = $this->fecha?->copy()->addYears($alto ? 1 : 2);
    }

    public function cobertura(): ?int
    {
        return $this->poblacion ? (int) round(100 * $this->evaluados / $this->poblacion) : null;
    }
}
