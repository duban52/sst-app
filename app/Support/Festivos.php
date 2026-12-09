<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Festivos de Colombia (Ley 51 de 1983, "Ley Emiliani"): fijos, trasladables al lunes y los que dependen de la Pascua. */
class Festivos
{
    private static array $cache = [];

    /** @return array<string, string> fecha Y-m-d => nombre */
    public static function del(int $anio): array
    {
        if (isset(self::$cache[$anio])) {
            return self::$cache[$anio];
        }
        $f = [];
        $poner = function (Carbon $c, string $n) use (&$f) {
            $k = $c->toDateString();
            $f[$k] = isset($f[$k]) ? $f[$k].' y '.$n : $n;
        };
        $fijo = fn (int $m, int $d, string $n) => $poner(Carbon::create($anio, $m, $d), $n);
        // Se corren al lunes siguiente si no caen en lunes.
        $lunes = fn (Carbon $c, string $n) => $poner($c->isMonday() ? $c : $c->copy()->next(Carbon::MONDAY), $n);

        $fijo(1, 1, 'Año Nuevo');
        $fijo(5, 1, 'Día del Trabajo');
        $fijo(7, 20, 'Día de la Independencia');
        $fijo(8, 7, 'Batalla de Boyacá');
        $fijo(12, 8, 'Inmaculada Concepción');
        $fijo(12, 25, 'Navidad');
        foreach ([[1, 6, 'Reyes Magos'], [3, 19, 'San José'], [6, 29, 'San Pedro y San Pablo'], [8, 15, 'Asunción de la Virgen'],
            [10, 12, 'Día de la Raza'], [11, 1, 'Todos los Santos'], [11, 11, 'Independencia de Cartagena']] as [$m, $d, $n]) {
            $lunes(Carbon::create($anio, $m, $d), $n);
        }
        $pascua = self::pascua($anio);
        $poner($pascua->copy()->subDays(3), 'Jueves Santo');
        $poner($pascua->copy()->subDays(2), 'Viernes Santo');
        $lunes($pascua->copy()->addDays(39), 'Ascensión del Señor');
        $lunes($pascua->copy()->addDays(60), 'Corpus Christi');
        $lunes($pascua->copy()->addDays(68), 'Sagrado Corazón');
        ksort($f);

        return self::$cache[$anio] = $f;
    }

    public static function es(Carbon $dia): bool
    {
        return isset(self::del($dia->year)[$dia->toDateString()]);
    }

    /** Domingo de Pascua (algoritmo anónimo gregoriano), sin depender de la extensión calendar. */
    public static function pascua(int $y): Carbon
    {
        $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100;
        $d = intdiv($b, 4); $e = $b % 4; $g = intdiv(8 * $b + 13, 25);
        $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mes = intdiv($h + $l - 7 * $m + 114, 31);
        $dia = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($y, $mes, $dia)->startOfDay();
    }
}
