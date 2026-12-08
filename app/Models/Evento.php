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
        'incidente' => 'Incidente (casi accidente)', 'enfermedad' => 'Enfermedad laboral', 'condicion' => 'Peligro, condición o acto inseguro',
    ];

    /** Requieren FURAT a la ARL e investigación con equipo (Res. 1401, arts. 4 y 7). */
    public const ACCIDENTES = ['accidente', 'accidente_grave', 'accidente_mortal', 'enfermedad'];

    public const ESTADOS = ['reportado' => 'Reportado', 'investigado' => 'Investigado', 'cerrado' => 'Cerrado'];

    protected $guarded = ['id', 'empresa_id'];

    protected $casts = ['ocurrido_at' => 'datetime', 'furat_at' => 'datetime', 'investigado_at' => 'datetime', 'cerrado_at' => 'datetime', 'equipo' => 'array', 'vial' => 'boolean',
        'eps_reportado_at' => 'date', 'arl_cierre_at' => 'date'];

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
    /** Lo que debe tener la carpeta de cada accidente de trabajo; las etapas con archivo admiten soportes. */
    public const CARPETA = [
        'version' => ['1. Versión del implicado', true], 'furat' => ['2. FURAT radicado ante la ARL', false], 'furat_firmado' => ['2.1 FURAT firmado', true],
        'incapacidad' => ['3. Incapacidad', true], 'eps' => ['4. Reporte del AT a la EPS', true], 'investigacion' => ['5. Investigación del AT', false],
        'fotos' => ['6. Registro fotográfico', true], 'leccion' => ['7. Lección aprendida', false], 'acciones' => ['8. Planes de acción', false],
        'preventivos' => ['9. Planes de acción preventivos (antes del AT)', true], 'arl_cierre' => ['10. Cierre administrativo ARL', true],
    ];

    public function archivos()
    {
        return $this->hasMany(EventoArchivo::class);
    }

    /** etapa => [etiqueta, true cumple | false falta | null no aplica, detalle]. */
    public function carpeta(): array
    {
        $arch = $this->archivos->groupBy('etapa');
        $tiene = fn ($e) => isset($arch[$e]);
        $incap = $this->trabajador_id && Incapacidad::where('trabajador_id', $this->trabajador_id)->where('origen', 'accidente_trabajo')
            ->where('desde', '>=', $this->ocurrido_at->toDateString())->exists();
        $estado = [
            'version' => [$this->version_implicado || $tiene('version'), $this->version_implicado],
            'furat' => [(bool) $this->furat_at, $this->furat_radicado],
            'furat_firmado' => [$tiene('furat_firmado'), null],
            'incapacidad' => [$this->investigado_at && ! $this->dias_incapacidad ? null : ($tiene('incapacidad') || $incap), $incap ? 'Registrada en Incapacidades' : null],
            'eps' => [(bool) $this->eps_reportado_at, $this->eps_reportado_at?->format('d/m/Y')],
            'investigacion' => [(bool) $this->investigado_at, $this->investigado_at?->format('d/m/Y')],
            'fotos' => [$tiene('fotos'), $tiene('fotos') ? $arch['fotos']->count().' fotos' : null],
            'leccion' => [(bool) $this->leccion, $this->leccion],
            'acciones' => [$this->acciones()->exists(), $this->acciones()->count().' acciones'],
            'preventivos' => [(bool) $this->preventivos || $tiene('preventivos'), $this->preventivos],
            'arl_cierre' => [(bool) $this->arl_cierre_at, $this->arl_cierre_at?->format('d/m/Y')],
        ];

        return collect(self::CARPETA)->map(fn ($c, $k) => [$c[0], ...$estado[$k]])->all();
    }

    /** Etapas de la carpeta que faltan (solo accidentes y enfermedades laborales). */
    public function carpetaFaltante(): array
    {
        return $this->esAccidente() ? array_values(array_map(fn ($c) => $c[0], array_filter($this->carpeta(), fn ($c) => $c[1] === false))) : [];
    }
}
