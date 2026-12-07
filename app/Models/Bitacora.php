<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;

class Bitacora extends Model
{
    protected $table = 'bitacora';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['detalle' => 'array'];

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function empresa()
    {
        return $this->belongsTo(Empresa::class);
    }

    public static function log(string $accion, ?Model $modelo = null, array $detalle = []): void
    {
        static::create([
            'empresa_id' => Tenant::id(),
            'user_id' => auth()->id(),
            'accion' => $accion,
            'modelo' => $modelo ? class_basename($modelo) : null,
            'modelo_id' => $modelo?->getKey(),
            'detalle' => $detalle ?: null,
            'ip' => request()->ip(),
        ]);
    }
}
