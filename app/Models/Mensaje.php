<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Tip de autocuidado al terminar un formato, o recordatorio a una hora fija (pausa activa o visual). */
class Mensaje extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    public const TIPOS = ['tip' => 'Al terminar un formato', 'pausa' => 'Recordatorio a una hora fija'];

    public const MOMENTOS = ['preop' => 'Preoperacional', 'ats' => 'ATS', 'alturas' => 'Permiso de alturas', 'todos' => 'Cualquier formato'];

    public const DIAS = ['lv' => 'Lunes a viernes', 'ls' => 'Lunes a sábado', 'todos' => 'Todos los días'];

    public const GRUPOS = ['todos' => 'Todo el personal', 'operativos' => 'Personal operativo', 'oficina' => 'Personal de oficina'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['activo' => 'boolean'];

    public function entregas()
    {
        return $this->hasMany(MensajeEntrega::class);
    }
}
