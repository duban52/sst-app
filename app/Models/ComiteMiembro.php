<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ComiteMiembro extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    public const COMITES = ['copasst' => 'COPASST', 'vigia' => 'Vigía de SST', 'convivencia' => 'Comité de convivencia laboral', 'seguridad_vial' => 'Comité de seguridad vial (PESV)'];

    public const ROLES = ['presidente' => 'Presidente', 'secretario' => 'Secretario', 'miembro' => 'Miembro', 'vigia' => 'Vigía', 'lider' => 'Líder del PESV'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['principal' => 'boolean', 'desde' => 'date', 'hasta' => 'date'];

    public function trabajador()
    {
        return $this->belongsTo(Trabajador::class)->withTrashed();
    }

    /** ¿El usuario es miembro vigente de ese comité? */
    public static function esMiembro(User $u, string $comite): bool
    {
        return $u->trabajador && static::where('comite', $comite)->where('trabajador_id', $u->trabajador->id)
            ->where(fn ($q) => $q->whereNull('hasta')->orWhere('hasta', '>=', today()))->exists();
    }
}
