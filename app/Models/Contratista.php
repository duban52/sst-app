<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contratista extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    public const DOCUMENTOS = ['arl_vence' => 'Afiliación ARL de su personal', 'poliza_vence' => 'Póliza', 'contrato_fin' => 'Contrato'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['contrato_fin' => 'date', 'arl_vence' => 'date', 'poliza_vence' => 'date', 'sgsst_puntaje' => 'float'];

    /** [documento, fecha] del vencimiento más próximo. */
    public function proximoVencimiento(): ?array
    {
        return collect(self::DOCUMENTOS)->map(fn ($l, $c) => $this->$c ? [$l, $this->$c] : null)->filter()->sortBy(fn ($x) => $x[1])->first();
    }
}
