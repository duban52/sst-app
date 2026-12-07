<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Trabajador extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $table = 'trabajadores';

    protected $attributes = ['activo' => true, 'apto_alturas' => false];

    protected $guarded = ['id', 'empresa_id', 'user_id', 'firma_path'];

    protected $casts = [
        'licencia_vence' => 'date',
        'alturas_certificado_vence' => 'date',
        'examen_medico_vence' => 'date',
        'apto_alturas' => 'boolean',
        'activo' => 'boolean',
    ];

    public const DOCUMENTOS = [
        'licencia_vence' => 'Licencia de conducción',
        'alturas_certificado_vence' => 'Certificado de alturas',
        'examen_medico_vence' => 'Examen médico ocupacional',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Documentos vencidos a la fecha, por etiqueta. */
    public function vencidos(): array
    {
        return collect(self::DOCUMENTOS)
            ->filter(fn ($label, $campo) => $this->$campo && $this->$campo->isPast() && ! $this->$campo->isToday())
            ->values()->all();
    }

    /** Motivos que impiden a este trabajador ejecutar trabajo en alturas (Res. 4272 de 2021). */
    public function impedimentosAlturas(): array
    {
        $motivos = [];
        if (! $this->apto_alturas) {
            $motivos[] = 'sin concepto médico apto para alturas';
        }
        if (! $this->alturas_certificado_vence || $this->alturas_certificado_vence->endOfDay()->isPast()) {
            $motivos[] = 'certificado de alturas vencido o sin registrar';
        }
        if ($this->examen_medico_vence && $this->examen_medico_vence->endOfDay()->isPast()) {
            $motivos[] = 'examen médico vencido';
        }
        if (! $this->arl) {
            $motivos[] = 'sin ARL registrada';
        }

        return $motivos;
    }
}
