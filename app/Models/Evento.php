<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Incidente, accidente, enfermedad laboral o reporte de acto o condición insegura (Res. 1401 de 2007). */
class Evento extends Model
{
    use PerteneceAEmpresa, SoftDeletes;

    public const TIPOS = [
        'accidente' => 'Accidente de trabajo', 'accidente_grave' => 'Accidente de trabajo grave', 'accidente_mortal' => 'Accidente de trabajo mortal',
        'incidente' => 'Incidente (casi accidente)', 'enfermedad' => 'Enfermedad laboral', 'condicion' => 'Condición o acto inseguro',
    ];

    /** Requieren FURAT a la ARL e investigación con equipo (Res. 1401, arts. 4 y 7). */
    public const ACCIDENTES = ['accidente', 'accidente_grave', 'accidente_mortal', 'enfermedad'];

    public const ESTADOS = ['reportado' => 'Reportado', 'investigado' => 'Investigado', 'cerrado' => 'Cerrado'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['ocurrido_at' => 'datetime', 'furat_at' => 'datetime', 'investigado_at' => 'datetime', 'cerrado_at' => 'datetime', 'equipo' => 'array', 'vial' => 'boolean'];

    public function trabajador()
    {
        return $this->belongsTo(Trabajador::class)->withTrashed();
    }

    public function vehiculo()
    {
        return $this->belongsTo(Vehiculo::class)->withTrashed();
    }

    public function reportante()
    {
        return $this->belongsTo(User::class, 'reportado_por');
    }

    public function acciones()
    {
        return $this->hasMany(Accion::class, 'origen_id')->where('origen', 'accidente');
    }

    public function esAccidente(): bool
    {
        return in_array($this->tipo, self::ACCIDENTES, true);
    }

    /** El FURAT va a la ARL dentro de los 2 días hábiles siguientes (Decreto 1295, art. 62). */
    public function furatLimite()
    {
        // ponytail: días hábiles de lunes a viernes, sin festivos; agregar calendario de festivos si se necesita exacto.
        return $this->ocurrido_at->copy()->startOfDay()->addWeekdays(2)->endOfDay();
    }

    /** Investigación dentro de los 15 días siguientes (Res. 1401, art. 4). Los reportes de condiciones no la requieren. */
    public function investigacionLimite()
    {
        return $this->ocurrido_at->copy()->addDays(15)->endOfDay();
    }
}
