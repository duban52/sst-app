<?php

namespace App\Models;

use App\Support\Recargos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class HoraExtra extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    protected $table = 'horas_extra';

    public const ESTADOS = [
        'pendiente' => 'Pendiente de aprobación',
        'aprobada' => 'Aprobada',
        'rechazada' => 'Rechazada',
    ];

    /** Columna => nombre corto. El recargo de cada tipo lo da Recargos::porcentajes() según la fecha. */
    public const TIPOS = [
        'diurnas' => 'Extra diurna',
        'nocturnas' => 'Extra nocturna',
        'diurnas_festivo' => 'Extra diurna dominical o festiva',
        'nocturnas_festivo' => 'Extra nocturna dominical o festiva',
    ];

    /** Perfiles que registran, editan y aprueban horas extra: todos menos el personal operativo (técnicos). */
    public const ROLES = ['gerencia', 'admin_sst', 'supervisor', 'gestion_humana'];

    protected $guarded = ['id', 'empresa_id'];

    protected $attributes = ['estado' => 'pendiente'];

    protected $casts = [
        'fecha' => 'date',
        'aprobado_at' => 'datetime',
        'horas' => 'float',
        'diurnas' => 'float',
        'nocturnas' => 'float',
        'diurnas_festivo' => 'float',
        'nocturnas_festivo' => 'float',
    ];

    public function trabajador()
    {
        return $this->belongsTo(Trabajador::class)->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function aprobador()
    {
        return $this->belongsTo(User::class, 'aprobado_por')->withTrashed();
    }

    /** Recalcula el total y el reparto por tipo a partir de la fecha y las horas de inicio y fin. */
    public function calcular(): static
    {
        $tipos = Recargos::clasificar($this->fecha, $this->hora_inicio, $this->hora_fin);
        $this->fill($tipos + ['horas' => round(array_sum($tipos), 2)]);

        return $this;
    }

    /** Termina al día siguiente (p. ej. de 8:00 p. m. a 2:00 a. m.). */
    public function pasaMedianoche(): bool
    {
        return $this->hora_fin <= $this->hora_inicio;
    }

    public function editable(): bool
    {
        return $this->estado !== 'aprobada';
    }

    /** Texto corto del reparto: "2 h diurna · 1 h nocturna". */
    public function reparto(): string
    {
        $cortos = ['diurnas' => 'diurna', 'nocturnas' => 'nocturna', 'diurnas_festivo' => 'dom./fest. diurna', 'nocturnas_festivo' => 'dom./fest. nocturna'];

        return collect($cortos)->filter(fn ($l, $k) => $this->$k > 0)
            ->map(fn ($l, $k) => Recargos::horas($this->$k).' h '.$l)->implode(' · ');
    }
}
