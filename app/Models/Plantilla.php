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

    public function esPreoperacional(): bool
    {
        return str_starts_with($this->clave, 'preop_');
    }
}
