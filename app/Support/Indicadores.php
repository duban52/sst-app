<?php

namespace App\Support;

use App\Models\Evento;
use App\Models\Incapacidad;
use App\Models\Indicador;
use App\Models\Trabajador;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Indicadores mínimos del SG-SST (Res. 0312 de 2019, art. 30). */
class Indicadores
{
    /** clave => [nombre, cómo se lee, periodicidad mínima] */
    public const NOMBRES = [
        'frecuencia' => ['Frecuencia de accidentalidad', 'Accidentes de trabajo en el mes por cada 100 trabajadores', 'Mensual'],
        'severidad' => ['Severidad de accidentalidad', 'Días perdidos y cargados por accidentes en el mes por cada 100 trabajadores', 'Mensual'],
        'mortalidad' => ['Proporción de accidentes mortales', '% de los accidentes del año que fueron mortales', 'Anual'],
        'prevalencia' => ['Prevalencia de enfermedad laboral', 'Casos nuevos y antiguos por cada 100.000 trabajadores', 'Anual'],
        'incidencia' => ['Incidencia de enfermedad laboral', 'Casos nuevos en el año por cada 100.000 trabajadores', 'Anual'],
        'ausentismo' => ['Ausentismo por causa médica', '% de los días programados del mes perdidos por incapacidad', 'Mensual'],
    ];

    public const MESES = [1 => 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];

    /** Datos del mes sacados de eventos, incapacidades y trabajadores. Sin guardar. */
    public static function calcular(int $empresaId, int $anio, int $mes): Indicador
    {
        $ini = Carbon::create($anio, $mes, 1)->startOfDay();
        $fin = $ini->copy()->endOfMonth();
        $eventos = fn () => Evento::withoutGlobalScopes()->where('empresa_id', $empresaId)->whereNull('deleted_at');
        $at = $eventos()->whereIn('tipo', ['accidente', 'accidente_grave', 'accidente_mortal'])->whereBetween('ocurrido_at', [$ini, $fin])->get();
        $incapacidades = Incapacidad::withoutGlobalScopes()->where('empresa_id', $empresaId)->whereNull('deleted_at')
            ->where('desde', '<=', $fin)->where('hasta', '>=', $ini)->get();
        $dias = fn ($origenes) => $incapacidades->whereIn('origen', $origenes)->sum(fn ($i) => $i->diasEntre($ini, $fin));
        // ponytail: trabajadores = activos al calcular; el comando del día 1 congela la foto del mes que cerró.
        $trabajadores = Trabajador::withoutGlobalScopes()->where('empresa_id', $empresaId)->whereNull('deleted_at')->where('activo', true)->count();

        $i = new Indicador([
            'anio' => $anio, 'mes' => $mes, 'trabajadores' => $trabajadores,
            'accidentes' => $at->count(), 'mortales' => $at->where('tipo', 'accidente_mortal')->count(),
            'dias_perdidos' => $dias(['accidente_trabajo']) + $at->sum('dias_cargados'),
            'el_nuevos' => $eventos()->where('tipo', 'enfermedad')->whereBetween('ocurrido_at', [$ini, $fin])->count(),
            'el_total' => $eventos()->where('tipo', 'enfermedad')->where('ocurrido_at', '<=', $fin)->count(),
            'dias_ausencia' => $dias(Incapacidad::CAUSA_MEDICA),
            'dias_programados' => $trabajadores * self::diasHabiles($ini),
        ]);
        $i->empresa_id = $empresaId;

        return $i;
    }

    /** Calcula y guarda (o reemplaza) el mes. */
    public static function guardar(int $empresaId, int $anio, int $mes): Indicador
    {
        $nuevo = self::calcular($empresaId, $anio, $mes);
        $fila = Indicador::withoutGlobalScopes()->where(['empresa_id' => $empresaId, 'anio' => $anio, 'mes' => $mes])->first() ?? new Indicador;
        $fila->forceFill($nuevo->getAttributes())->save();

        return $fila;
    }

    /** Los meses del año hasta hoy: los cerrados se guardan la primera vez que se piden; el mes en curso se calcula en vivo. */
    public static function anio(int $empresaId, int $anio): Collection
    {
        $guardados = Indicador::withoutGlobalScopes()->where('empresa_id', $empresaId)->where('anio', $anio)->get()->keyBy('mes');
        $hasta = $anio < now()->year ? 12 : ($anio > now()->year ? 0 : now()->month);

        return collect($hasta ? range(1, $hasta) : [])->mapWithKeys(fn ($m) => [$m => $guardados[$m]
            ?? (Carbon::create($anio, $m, 1)->endOfMonth()->isPast() ? self::guardar($empresaId, $anio, $m) : self::calcular($empresaId, $anio, $m))]);
    }

    /** Los 6 indicadores al cierre del último mes de $meses (los anuales se acumulan desde enero). */
    public static function valores(Collection $meses): array
    {
        $m = $meses->last();
        $d = fn ($a, $b, $k = 100) => $b ? round($k * $a / $b, 2) : 0.0;
        $promedio = $meses->avg('trabajadores');

        return [
            'frecuencia' => $d($m->accidentes, $m->trabajadores),
            'severidad' => $d($m->dias_perdidos, $m->trabajadores),
            'mortalidad' => $d($meses->sum('mortales'), $meses->sum('accidentes')),
            'prevalencia' => $d($m->el_total, $promedio, 100000),
            'incidencia' => $d($meses->sum('el_nuevos'), $promedio, 100000),
            'ausentismo' => $d($m->dias_ausencia, $m->dias_programados),
        ];
    }

    /** Serie mes a mes: [mes => valores acumulando el año hasta ese mes]. */
    public static function serie(Collection $meses): array
    {
        return $meses->keys()->mapWithKeys(fn ($k) => [$k => self::valores($meses->filter(fn ($_, $m) => $m <= $k))])->all();
    }

    /** Días de lunes a sábado del mes. ponytail: sin festivos ni turnos; reemplazar por programación real si la empresa la lleva. */
    public static function diasHabiles(Carbon $mes): int
    {
        $ini = $mes->copy()->startOfMonth();

        return collect(range(0, $ini->daysInMonth - 1))->reject(fn ($d) => $ini->copy()->addDays($d)->isSunday())->count();
    }
}
