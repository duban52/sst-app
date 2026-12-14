<?php

namespace App\Support;

use App\Models\HoraExtra;
use App\Models\Incapacidad;
use App\Models\Registro;
use App\Models\Trabajador;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Novedades de nómina de un período: horas extra aprobadas (por tipo), permisos laborales e incapacidades.
 * Los permisos suman al resumen solo cuando están aprobados; los que siguen en trámite salen en el detalle con su estado.
 */
class Novedades
{
    /** Quincena que contiene la fecha: del 1 al 15 o del 16 al fin de mes. */
    public static function quincena(?Carbon $dia = null): array
    {
        $dia ??= today();

        return $dia->day <= 15
            ? [$dia->copy()->startOfMonth(), $dia->copy()->day(15)]
            : [$dia->copy()->day(16), $dia->copy()->endOfMonth()->startOfDay()];
    }

    /** Fechas de la consulta, acotadas a 3 meses; sin fechas, la quincena actual. */
    public static function rango(?string $desde, ?string $hasta): array
    {
        try {
            [$d, $h] = $desde && $hasta ? [Carbon::parse($desde)->startOfDay(), Carbon::parse($hasta)->startOfDay()] : self::quincena();
        } catch (\Throwable) {
            [$d, $h] = self::quincena();
        }
        if ($h->lt($d)) {
            [$d, $h] = [$h, $d];
        }
        if ($d->diffInDays($h) > 92) {
            $h = $d->copy()->addDays(92);
        }

        return [$d, $h];
    }

    public static function periodo(Carbon $desde, Carbon $hasta, ?int $trabajador = null): array
    {
        $horas = HoraExtra::with(['trabajador', 'aprobador'])->where('estado', 'aprobada')
            ->whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])
            ->when($trabajador, fn ($q) => $q->where('trabajador_id', $trabajador))
            ->get()->sortBy([fn ($a, $b) => $a->fecha <=> $b->fecha, fn ($a, $b) => strcmp($a->trabajador->nombre, $b->trabajador->nombre)])->values();
        $horasPendientes = HoraExtra::where('estado', 'pendiente')->whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])
            ->when($trabajador, fn ($q) => $q->where('trabajador_id', $trabajador))->count();

        $permisos = self::permisos($desde, $hasta, $trabajador);

        $incapacidades = Incapacidad::with('trabajador')->where('desde', '<=', $hasta)->where('hasta', '>=', $desde)
            ->when($trabajador, fn ($q) => $q->where('trabajador_id', $trabajador))->orderBy('desde')->get()
            ->map(fn ($i) => ['incapacidad' => $i, 'trabajador' => $i->trabajador, 'dias' => $i->diasEntre($desde, $hasta)]);

        $ids = $horas->pluck('trabajador_id')->merge($permisos->pluck('trabajador.id'))->merge($incapacidades->pluck('trabajador.id'))->filter()->unique();
        $resumen = Trabajador::withTrashed()->whereIn('id', $ids)->orderBy('nombre')->get()->map(function (Trabajador $t) use ($horas, $permisos, $incapacidades) {
            $suyas = $horas->where('trabajador_id', $t->id);
            $p = $permisos->filter(fn ($x) => $x['trabajador']?->id === $t->id);
            $aprobados = $p->where('aprobado', true);
            $rem = $aprobados->where('remunerado', '!==', 'No');
            $noRem = $aprobados->where('remunerado', 'No');
            $tramite = $p->where('aprobado', false)->count();

            return [
                'trabajador' => $t,
                'tipos' => collect(HoraExtra::TIPOS)->map(fn ($l, $k) => round($suyas->sum($k), 2))->all(),
                'total_extra' => round($suyas->sum('horas'), 2),
                'permiso_rem_horas' => round($rem->sum('horas'), 2),
                'permiso_rem_dias' => $rem->sum('dias'),
                'permiso_norem_horas' => round($noRem->sum('horas'), 2),
                'permiso_norem_dias' => $noRem->sum('dias'),
                'incapacidad_dias' => $incapacidades->filter(fn ($x) => $x['trabajador']?->id === $t->id)->sum('dias'),
                'nota' => $tramite ? ($tramite === 1 ? '1 permiso en trámite' : "$tramite permisos en trámite") : '',
            ];
        })->values();

        $totales = collect(HoraExtra::TIPOS)->map(fn ($l, $k) => round($horas->sum($k), 2))->all();

        return [
            'horas' => $horas,
            'horas_pendientes' => $horasPendientes,
            'permisos' => $permisos,
            'incapacidades' => $incapacidades,
            'resumen' => $resumen,
            'totales' => $totales + ['horas' => round($horas->sum('horas'), 2)],
            'porcentajes' => Recargos::porcentajes($hasta),
            'cambia_recargo' => Recargos::porcentajes($desde) !== Recargos::porcentajes($hasta),
            'aprobadores' => $horas->pluck('aprobador')->filter()->unique('id')->values(),
        ];
    }

    /** Permisos laborales (formato "permiso") que caen en el período, sin los rechazados. */
    public static function permisos(Carbon $desde, Carbon $hasta, ?int $trabajador = null): Collection
    {
        $nombres = Trabajador::withTrashed()->get()->keyBy('id');

        return Registro::where('clave', 'permiso')->whereNotIn('estado', ['rechazado'])
            ->where('created_at', '>=', $desde->copy()->subMonths(3))->orderBy('created_at')->get()
            ->map(function (Registro $r) use ($desde, $hasta, $nombres) {
                $tid = $r->valor('empleado');
                $porHoras = $r->valor('modalidad') === 'Horas';
                $ini = $porHoras ? $r->valor('fecha_permiso') : ($r->valor('desde') ?? $r->valor('fecha_permiso'));
                if (! $ini) {
                    return null;
                }
                $ini = Carbon::parse($ini)->startOfDay();
                $fin = $porHoras ? $ini->copy() : Carbon::parse($r->valor('hasta') ?? $ini)->startOfDay();
                if ($fin->lt($desde) || $ini->gt($hasta)) {
                    return null;
                }
                $a = $ini->copy()->max($desde);
                $b = $fin->copy()->min($hasta);

                return [
                    'registro' => $r,
                    'trabajador' => $nombres[$tid] ?? null,
                    'modalidad' => $porHoras ? 'Horas' : 'Días',
                    'fecha' => $porHoras
                        ? $ini->format('d/m/Y').' '.$r->valor('hora_salida').' a '.$r->valor('hora_regreso')
                        : $ini->format('d/m/Y').($fin->ne($ini) ? ' a '.$fin->format('d/m/Y') : ''),
                    'inicio' => $ini,
                    'horas' => $porHoras ? (float) $r->valor('total_horas') : 0,
                    'dias' => $porHoras ? 0 : (int) $a->diffInDays($b) + 1,
                    'motivo' => trim($r->valor('motivo').($r->valor('detalle') ? ': '.$r->valor('detalle') : '')),
                    'remunerado' => $r->valor('remunerado'),
                    'cruza_extras' => $r->valor('horas_extras'),
                    'aprobado' => $r->estado === 'aprobado',
                    'estado' => Registro::ESTADOS[$r->estado] ?? $r->estado,
                ];
            })
            ->filter()
            ->when($trabajador, fn ($c) => $c->filter(fn ($p) => $p['trabajador']?->id === $trabajador))
            ->sortBy([fn ($a, $b) => $a['inicio'] <=> $b['inicio']])->values();
    }
}
