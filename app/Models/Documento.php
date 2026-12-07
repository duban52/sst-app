<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Una versión de un documento del SG-SST. Las versiones anteriores quedan obsoletas y se conservan 20 años. */
class Documento extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    public const TIPOS = [
        'politica' => 'Política', 'manual' => 'Manual', 'programa' => 'Programa', 'procedimiento' => 'Procedimiento',
        'instructivo' => 'Instructivo', 'plan' => 'Plan', 'reglamento' => 'Reglamento', 'formato' => 'Formato', 'otro' => 'Otro',
    ];

    public const ESTADOS = ['borrador' => 'En revisión', 'vigente' => 'Vigente', 'obsoleto' => 'Obsoleto'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['requiere_lectura' => 'boolean', 'revisar_antes' => 'date', 'aprobado_at' => 'datetime'];

    public function lecturas()
    {
        return $this->hasMany(DocumentoLectura::class);
    }

    public function elaborador()
    {
        return $this->belongsTo(User::class, 'elaborado_por');
    }

    public function aprobador()
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    /** Todas las versiones del mismo código, la más reciente primero. */
    public function versiones()
    {
        return static::where('codigo', $this->codigo)->orderByDesc('version');
    }

    /** Documentos vigentes que el usuario debe leer y aún no ha confirmado. */
    public static function pendientesDeLeer(User $u)
    {
        return static::where('estado', 'vigente')->where('requiere_lectura', true)
            ->whereDoesntHave('lecturas', fn ($q) => $q->where('user_id', $u->id))->orderBy('codigo');
    }
}
