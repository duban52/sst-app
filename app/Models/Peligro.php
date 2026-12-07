<?php

namespace App\Models;

use App\Support\Gtc45;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Fila de la matriz de identificación de peligros y valoración de riesgos (GTC 45). */
class Peligro extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['rutinaria' => 'boolean', 'requisito_legal' => 'boolean'];

    public function np(): int
    {
        return Gtc45::np($this->nd, $this->ne);
    }

    public function nr(): int
    {
        return $this->np() * $this->nc;
    }

    /** [nivel I-IV, aceptabilidad, significado] */
    public function nivel(): array
    {
        return Gtc45::nivelRiesgo($this->nr());
    }
}
