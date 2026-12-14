<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Horas extra y recargos en Colombia (CST art. 168 a 179, modificados por la Ley 2466 de 2025).
 * - Jornada nocturna: de 9:00 p. m. a 6:00 a. m.; desde el 25 de diciembre de 2025, de 7:00 p. m. a 6:00 a. m.
 * - Hora extra diurna: 25 % de recargo; nocturna: 75 %.
 * - Domingo o festivo: 75 %; 80 % desde el 1 de julio de 2025, 90 % desde el 1 de julio de 2026 y 100 % desde el 1 de julio de 2027.
 * - La hora extra en domingo o festivo suma ambos recargos (p. ej. diurna: 25 % + 90 %).
 */
class Recargos
{
    /** Día en que cada recargo dominical empieza a regir. */
    private const DOMINICAL = ['2000-01-01' => 75, '2025-07-01' => 80, '2026-07-01' => 90, '2027-07-01' => 100];

    public static function dominical(Carbon $fecha): int
    {
        $pct = 75;
        foreach (self::DOMINICAL as $desde => $p) {
            if ($fecha->toDateString() >= $desde) {
                $pct = $p;
            }
        }

        return $pct;
    }

    /** Hora (0-23) en que empieza la jornada nocturna ese día. */
    public static function inicioNocturna(Carbon $fecha): int
    {
        return $fecha->toDateString() >= '2025-12-25' ? 19 : 21;
    }

    /** Recargo de cada tipo de hora extra para la fecha, en %. */
    public static function porcentajes(Carbon $fecha): array
    {
        $dom = self::dominical($fecha);

        return ['diurnas' => 25, 'nocturnas' => 75, 'diurnas_festivo' => 25 + $dom, 'nocturnas_festivo' => 75 + $dom];
    }

    public static function esDominicalOFestivo(Carbon $dia): bool
    {
        return $dia->isSunday() || Festivos::es($dia);
    }

    /**
     * Reparte un turno de horas extra en los cuatro tipos, minuto a minuto. Si la hora final es igual o menor
     * que la inicial, el turno termina al día siguiente. Cada minuto toma el tipo del día en que cae.
     *
     * @return array{diurnas: float, nocturnas: float, diurnas_festivo: float, nocturnas_festivo: float}
     */
    public static function clasificar(Carbon $fecha, string $inicio, string $fin): array
    {
        $a = $fecha->copy()->setTimeFromTimeString($inicio);
        $b = $fecha->copy()->setTimeFromTimeString($fin);
        if ($b->lte($a)) {
            $b->addDay();
        }
        $min = ['diurnas' => 0, 'nocturnas' => 0, 'diurnas_festivo' => 0, 'nocturnas_festivo' => 0];
        for ($t = $a->copy(); $t->lt($b); $t->addMinute()) {
            $noche = $t->hour >= self::inicioNocturna($t) || $t->hour < 6;
            $festivo = self::esDominicalOFestivo($t->copy()->startOfDay());
            $min[($noche ? 'nocturnas' : 'diurnas').($festivo ? '_festivo' : '')]++;
        }

        return array_map(fn ($m) => round($m / 60, 2), $min);
    }

    /** 2 → "2"; 1.5 → "1,5"; 0.33 → "0,33". */
    public static function horas(?float $h): string
    {
        return $h === null ? '' : rtrim(rtrim(number_format($h, 2, ',', '.'), '0'), ',');
    }
}
