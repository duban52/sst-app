<?php

namespace App\Support;

use App\Http\Controllers\RegistroController;
use App\Models\Incapacidad;
use App\Models\Registro;
use App\Models\Trabajador;
use App\Models\Vehiculo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reportes de cumplimiento: quién debía llenar el preoperacional y no lo hizo (por día),
 * cuántos formatos diligenció o firmó cada trabajador y qué registros siguen pendientes.
 * Todo queda dentro de la empresa activa por el alcance global de los modelos.
 */
class Cumplimiento
{
    /** Estado de un día en la matriz del preoperacional => [símbolo, etiqueta]. */
    public const ESTADOS = [
        'ok' => ['✓', 'Diligenciado'],
        'no_apto' => ['!', 'Diligenciado, resultado NO APTO'],
        'falta' => ['✗', 'No diligenciado'],
        'incapacidad' => ['I', 'Incapacidad'],
        'permiso' => ['P', 'Permiso aprobado'],
        'no_laboral' => ['·', 'No laborable (domingo, festivo o fuera de la jornada elegida)'],
        'sin_asignar' => ['', 'Antes del ingreso del trabajador'],
        'hoy' => ['…', 'Hoy, aún no lo ha diligenciado'],
        'futuro' => ['', 'Día que no ha llegado'],
    ];

    public const JORNADAS = ['lun-sab' => 'Lunes a sábado', 'lun-vie' => 'Lunes a viernes', 'todos' => 'Todos los días'];

    /** Máximo de días por consulta: la matriz no debe crecer sin límite. */
    public const MAX_DIAS = 62;

    /** Formatos que se cuentan en el reporte de actividad por trabajador. */
    public const TIPOS_ACTIVIDAD = ['preop', 'ats', 'alturas', 'inspecciones', 'epp', 'capacitaciones', 'permisos'];

    /** Desde/hasta del filtro, con valores por defecto (mes en curso hasta hoy) y el rango acotado. */
    public static function rango(?string $desde, ?string $hasta): array
    {
        $d = self::fecha($desde) ?? now()->startOfMonth();
        $h = self::fecha($hasta) ?? now()->startOfDay();
        if ($h->lt($d)) {
            [$d, $h] = [$h, $d];
        }
        if ($d->diffInDays($h) >= self::MAX_DIAS) {
            $d = $h->copy()->subDays(self::MAX_DIAS - 1);
        }

        return [$d->startOfDay(), $h->startOfDay()];
    }

    private static function fecha(?string $v): ?Carbon
    {
        try {
            return $v ? Carbon::createFromFormat('Y-m-d', $v)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** ¿Se exige el preoperacional ese día según la jornada elegida? */
    public static function laborable(Carbon $dia, string $jornada, bool $festivos): bool
    {
        if ($festivos && Festivos::es($dia)) {
            return false;
        }

        return match ($jornada) {
            'lun-vie' => ! $dia->isWeekend(),
            'todos' => true,
            default => ! $dia->isSunday(),
        };
    }

    /**
     * Matriz trabajador × día del preoperacional. Deben llenarlo los trabajadores activos con un vehículo activo asignado
     * (conductor en la hoja del vehículo). Cuenta como diligenciado el preoperacional que hizo el trabajador o en el que firmó
     * como conductor, de cualquier vehículo. Incapacidades y permisos aprobados por días lo justifican.
     *
     * @return array{dias: Collection<int, Carbon>, filas: Collection<int, array>, detalle: Collection<int, array>, totales: array}
     */
    public static function preoperacional(Carbon $desde, Carbon $hasta, array $f = []): array
    {
        $jornada = isset(self::JORNADAS[$f['jornada'] ?? '']) ? $f['jornada'] : 'lun-sab';
        $festivos = (bool) ($f['festivos'] ?? true);
        $dias = collect();
        for ($d = $desde->copy(); $d->lte($hasta); $d->addDay()) {
            $dias->push($d->copy());
        }

        $vehiculos = Vehiculo::where('activo', true)->whereNotNull('conductor_id')
            ->when($f['vehiculo_tipo'] ?? null, fn ($q, $t) => $q->where('tipo', $t))
            ->orderBy('placa')->get()->groupBy('conductor_id');
        $trabajadores = Trabajador::where('activo', true)->whereIn('id', $vehiculos->keys())
            ->when($f['trabajador'] ?? null, fn ($q, $t) => $q->whereKey($t))
            ->orderBy('nombre')->get();
        $ids = $trabajadores->pluck('id');
        $porUsuario = $trabajadores->whereNotNull('user_id')->pluck('id', 'user_id');

        // Preoperacionales del rango: por fecha en que se diligenció (los enviados sin señal traen su hora real).
        $hechos = [];
        Registro::where('clave', 'like', 'preop_%')
            ->where(fn ($q) => $q->whereBetween('created_at', [$desde, $hasta->copy()->endOfDay()])
                ->orWhereBetween('diligenciado_at', [$desde, $hasta->copy()->endOfDay()]))
            ->with('firmas:id,registro_id,trabajador_id')
            ->get(['id', 'user_id', 'vehiculo_id', 'resultado', 'created_at', 'diligenciado_at'])
            ->each(function ($r) use (&$hechos, $porUsuario) {
                $dia = ($r->diligenciado_at ?? $r->created_at)->toDateString();
                $quienes = $r->firmas->pluck('trabajador_id')->push($porUsuario[$r->user_id] ?? null)->filter()->unique();
                foreach ($quienes as $tid) {
                    $hechos[$tid][$dia] = ($hechos[$tid][$dia] ?? 'ok') === 'no_apto' || $r->resultado === 'no_apto' ? 'no_apto' : 'ok';
                }
            });

        // Ausencias justificadas.
        $ausente = [];
        Incapacidad::whereIn('trabajador_id', $ids)->where('desde', '<=', $hasta)->where('hasta', '>=', $desde)->get()
            ->each(function ($i) use (&$ausente, $desde, $hasta) {
                for ($d = $i->desde->max($desde)->copy(); $d->lte($i->hasta->min($hasta)); $d->addDay()) {
                    $ausente[$i->trabajador_id][$d->toDateString()] = 'incapacidad';
                }
            });
        Registro::where('clave', 'permiso')->where('estado', 'aprobado')->where('created_at', '>=', $desde->copy()->subMonths(3))->get()
            ->each(function ($r) use (&$ausente, $desde, $hasta) {
                $tid = $r->valor('empleado');
                $ini = $r->valor('desde') ?? ($r->valor('modalidad') === 'Días' ? $r->valor('fecha_permiso') : null);
                if (! $tid || ! $ini) {
                    return; // los permisos por horas no excusan el preoperacional del día
                }
                $fin = Carbon::parse($r->valor('hasta') ?? $ini)->min($hasta);
                for ($d = Carbon::parse($ini)->max($desde)->copy(); $d->lte($fin); $d->addDay()) {
                    $ausente[$tid][$d->toDateString()] ??= 'permiso';
                }
            });

        $hoy = today();
        $filas = $trabajadores->map(function (Trabajador $t) use ($dias, $hechos, $ausente, $vehiculos, $jornada, $festivos, $hoy) {
            $ingreso = $t->created_at?->copy()->startOfDay();
            $estados = [];
            foreach ($dias as $d) {
                $k = $d->toDateString();
                $estados[$k] = match (true) {
                    isset($hechos[$t->id][$k]) => $hechos[$t->id][$k],
                    $d->gt($hoy) => 'futuro',
                    $ingreso && $d->lt($ingreso) => 'sin_asignar',
                    ! self::laborable($d, $jornada, $festivos) => 'no_laboral',
                    isset($ausente[$t->id][$k]) => $ausente[$t->id][$k],
                    $d->eq($hoy) => 'hoy',
                    default => 'falta',
                };
            }
            $c = array_count_values($estados);
            // Un preoperacional hecho en domingo o festivo no suma días exigidos.
            $hechosExigidos = collect($estados)->filter(fn ($e, $k) => in_array($e, ['ok', 'no_apto'])
                && self::laborable(Carbon::parse($k), $jornada, $festivos) && (! $ingreso || Carbon::parse($k)->gte($ingreso)))->count();
            $faltas = $c['falta'] ?? 0;
            $exigidos = $hechosExigidos + $faltas;

            return [
                'trabajador' => $t,
                'placas' => $vehiculos[$t->id]->pluck('placa')->implode(', '),
                'dias' => $estados,
                'exigidos' => $exigidos,
                'cumplidos' => $hechosExigidos,
                'faltas' => $faltas,
                'justificados' => ($c['incapacidad'] ?? 0) + ($c['permiso'] ?? 0),
                'no_aptos' => $c['no_apto'] ?? 0,
                'pct' => $exigidos ? round(100 * $hechosExigidos / $exigidos, 1) : null,
            ];
        })->values();

        $detalle = $filas->flatMap(fn ($fila) => collect($fila['dias'])->filter(fn ($e) => $e === 'falta')
            ->map(fn ($e, $k) => ['fecha' => Carbon::parse($k), 'trabajador' => $fila['trabajador'], 'placas' => $fila['placas']])->values())
            ->sortBy([fn ($a, $b) => $a['fecha'] <=> $b['fecha'], fn ($a, $b) => strcmp($a['trabajador']->nombre, $b['trabajador']->nombre)])->values();

        $exigidos = $filas->sum('exigidos');

        return [
            'dias' => $dias,
            'filas' => $filas,
            'detalle' => $detalle,
            'totales' => [
                'trabajadores' => $filas->count(),
                'exigidos' => $exigidos,
                'cumplidos' => $filas->sum('cumplidos'),
                'faltas' => $filas->sum('faltas'),
                'justificados' => $filas->sum('justificados'),
                'no_aptos' => $filas->sum('no_aptos'),
                'pct' => $exigidos ? round(100 * $filas->sum('cumplidos') / $exigidos, 1) : null,
                'jornada' => self::JORNADAS[$jornada],
                'festivos' => $festivos,
            ],
        ];
    }

    /**
     * Cuántos formatos de cada tipo diligenció o firmó cada trabajador en el rango, y cuántas firmas tiene pendientes.
     *
     * @return array{tipos: array<string, string>, filas: Collection<int, array>}
     */
    public static function actividad(Carbon $desde, Carbon $hasta, array $f = []): array
    {
        $tipos = collect(self::TIPOS_ACTIVIDAD)->when($f['tipo'] ?? null, fn ($c, $t) => $c->intersect([$t]))
            ->mapWithKeys(fn ($t) => [$t => RegistroController::LISTAS[$t]])->all();
        $trabajadores = Trabajador::where('activo', true)->when($f['trabajador'] ?? null, fn ($q, $t) => $q->whereKey($t))->orderBy('nombre')->get();
        $porUsuario = $trabajadores->whereNotNull('user_id')->pluck('id', 'user_id');

        $conteo = [];
        $registros = Registro::where(function ($q) use ($tipos) {
            foreach (array_keys($tipos) as $t) {
                $q->orWhere('clave', 'like', RegistroController::CLAVES[$t]);
            }
        })->whereBetween('created_at', [$desde, $hasta->copy()->endOfDay()])
            ->with('firmas:id,registro_id,trabajador_id,firmado_at')->get(['id', 'clave', 'user_id', 'estado', 'created_at']);
        $pendientes = [];
        foreach ($registros as $r) {
            $tipo = self::tipoDe($r->clave);
            $quienes = $r->firmas->pluck('trabajador_id')->push($porUsuario[$r->user_id] ?? null)->filter()->unique();
            foreach ($quienes as $tid) {
                $conteo[$tid][$tipo] = ($conteo[$tid][$tipo] ?? 0) + 1;
            }
            if (! in_array($r->estado, ['rechazado', 'cerrado'])) {
                foreach ($r->firmas->whereNull('firmado_at') as $fi) {
                    $pendientes[$fi->trabajador_id] = ($pendientes[$fi->trabajador_id] ?? 0) + 1;
                }
            }
        }

        $filas = $trabajadores->map(fn ($t) => [
            'trabajador' => $t,
            'conteo' => collect($tipos)->map(fn ($n, $k) => $conteo[$t->id][$k] ?? 0)->all(),
            'total' => array_sum(array_intersect_key($conteo[$t->id] ?? [], $tipos)),
            'pendientes' => $pendientes[$t->id] ?? 0,
        ])->when(! empty($f['solo_sin']), fn ($c) => $c->where('total', 0))->values();

        return ['tipos' => $tipos, 'filas' => $filas];
    }

    /**
     * Registros que requieren acción: firmas o aprobación pendientes, rechazados, preoperacionales NO APTO
     * y permisos de alturas aprobados que no se han cerrado.
     */
    public static function pendientes(Carbon $desde, Carbon $hasta, array $f = []): Collection
    {
        $tipo = isset(RegistroController::CLAVES[$f['tipo'] ?? '']) ? $f['tipo'] : null;
        $tid = $f['trabajador'] ?? null;
        $uid = $tid ? Trabajador::find($tid)?->user_id : null;

        return Registro::whereBetween('created_at', [$desde, $hasta->copy()->endOfDay()])
            ->when($tipo, fn ($q) => $q->where('clave', 'like', RegistroController::CLAVES[$tipo]))
            ->when($tid, fn ($q) => $q->where(fn ($w) => $w->where('user_id', $uid ?? 0)->orWhereHas('firmas', fn ($fi) => $fi->where('trabajador_id', $tid))))
            ->where(fn ($q) => $q->whereIn('estado', ['borrador', 'pendiente', 'rechazado'])
                ->orWhere('resultado', 'no_apto')
                ->orWhere(fn ($w) => $w->where('clave', 'alturas')->where('estado', 'aprobado')))
            ->with(['user', 'vehiculo', 'firmas'])->orderBy('created_at')->limit(2000)->get()
            ->map(fn (Registro $r) => [
                'registro' => $r,
                'novedad' => self::novedad($r),
            ]);
    }

    public static function novedad(Registro $r): string
    {
        $sinFirma = $r->firmas->whereNull('firmado_at')->pluck('nombre');

        return collect([
            $r->resultado === 'no_apto' ? 'Preoperacional NO APTO: '.collect($r->alertas)->map(fn ($a) => $a['label'].(empty($a['obs']) ? '' : " ({$a['obs']})"))->implode(', ') : null,
            $r->estado === 'borrador' && $sinFirma->isNotEmpty() ? 'Falta firma de '.$sinFirma->implode(', ') : null,
            $r->estado === 'pendiente' ? 'Falta aprobación del supervisor o SST' : null,
            $r->estado === 'rechazado' ? 'Rechazado'.($r->motivo_rechazo ? ': '.$r->motivo_rechazo : '') : null,
            $r->clave === 'alturas' && $r->estado === 'aprobado' ? 'Permiso de alturas abierto: falta el cierre' : null,
        ])->filter()->implode(' · ');
    }

    public static function tipoDe(string $clave): ?string
    {
        foreach (RegistroController::CLAVES as $lista => $patron) {
            if (str_ends_with($patron, '%') ? str_starts_with($clave, rtrim($patron, '%')) : $clave === $patron) {
                return $lista;
            }
        }

        return null;
    }
}
