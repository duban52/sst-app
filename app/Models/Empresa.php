<?php

namespace App\Models;

use App\Support\MatrizLegalBase;
use App\Support\PlantillasBase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Empresa extends Model
{
    use SoftDeletes;

    protected $attributes = ['activo' => true, 'clase_riesgo' => 1];

    protected $guarded = ['id'];

    protected $casts = ['activo' => 'boolean'];

    protected static function booted(): void
    {
        // Cada empresa nueva arranca con los formatos base, que luego puede editar.
        static::created(function (Empresa $e) { PlantillasBase::crearPara($e); MatrizLegalBase::crearPara($e); \App\Support\Mensajes::crearPara($e); });
    }

    /** Estándares mínimos aplicables según la Resolución 0312 de 2019. */
    public function estandaresAplicables(int $trabajadores): int
    {
        if ($this->clase_riesgo >= 4 || $trabajadores > 50) {
            return 60;
        }

        return $trabajadores <= 10 ? 7 : 21;
    }

    public function plantillas()
    {
        return $this->hasMany(Plantilla::class);
    }
}
