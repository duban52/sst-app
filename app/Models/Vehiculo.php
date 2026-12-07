<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vehiculo extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    public const TIPOS = ['moto' => 'Moto', 'carro' => 'Carro / camioneta', 'motocarro' => 'Motocarro'];

    public const DOCUMENTOS = [
        'soat_vence' => 'SOAT',
        'tecnomecanica_vence' => 'Revisión técnico-mecánica',
        'poliza_vence' => 'Póliza todo riesgo',
    ];

    protected $attributes = ['activo' => true, 'kilometraje' => 0];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = [
        'soat_vence' => 'date',
        'tecnomecanica_vence' => 'date',
        'poliza_vence' => 'date',
        'activo' => 'boolean',
    ];

    protected function placa(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        // "Hxv 408" y "HXV408" son la misma placa.
        return \Illuminate\Database\Eloquent\Casts\Attribute::set(fn ($v) => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $v)));
    }

    public function conductor()
    {
        return $this->belongsTo(Trabajador::class, 'conductor_id');
    }

    public function registros()
    {
        return $this->hasMany(Registro::class);
    }

    /** SOAT y técnico-mecánica son obligatorios para circular; la póliza no. */
    public function documentosVencidos(): array
    {
        return collect(['soat_vence' => 'SOAT', 'tecnomecanica_vence' => 'Revisión técnico-mecánica'])
            ->filter(fn ($label, $campo) => $this->$campo && $this->$campo->endOfDay()->isPast())
            ->values()->all();
    }
}
