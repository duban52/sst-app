<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plantilla extends Model
{
    use PerteneceAEmpresa;

    public const PREOP = ['moto' => 'preop_moto', 'carro' => 'preop_carro', 'motocarro' => 'preop_motocarro'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['definicion' => 'array'];

    public static function deClave(string $clave): self
    {
        return static::where('clave', $clave)->firstOrFail();
    }

    /** Quién diligencia el formato: 'crean' en la definición (p. ej. solo SST entrega EPP); sin 'crean', todos los que llenan formatos. */
    public function puedeCrear(User $u): bool
    {
        return empty($this->definicion['crean']) || $u->esRol(...$this->definicion['crean']);
    }

    public static function puede(User $u, string $clave): bool
    {
        return (bool) static::where('clave', $clave)->first()?->puedeCrear($u);
    }

    /** Formatos que se barajan en pantalla por defecto: los de inspección y trabajo de riesgo, donde importa que se lean. */
    public const BARAJAR = ['ats', 'alturas'];

    /**
     * Las preguntas se muestran en otro orden cada vez que se abre el formulario, para que el trabajador las lea. Se puede cambiar por formato con 'barajar' => true|false en la definición.
     */
    public function barajaPreguntas(): bool
    {
        return (bool) ($this->definicion['barajar'] ?? ($this->esPreoperacional() || in_array($this->clave, self::BARAJAR, true)));
    }

    public function esPreoperacional(): bool
    {
        return str_starts_with($this->clave, 'preop_');
    }
}
