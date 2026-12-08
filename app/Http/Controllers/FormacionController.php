<?php

namespace App\Http\Controllers;

use App\Models\Formacion;
use App\Models\Trabajador;
use App\Support\Exportar;

/** Perfil de formación por trabajador: lo que tiene, lo que vence y lo que le falta. */
class FormacionController extends Controller
{
    public function consolidado(string $formato)
    {
        $f = Formacion::with('trabajador')->get()->groupBy('trabajador_id');
        $fecha = fn ($d) => $d?->format('d/m/Y') ?? '';
        $filas = Trabajador::where('activo', true)->orderBy('nombre')->get()->map(function ($t) use ($f, $fecha) {
            $mias = $f[$t->id] ?? collect();
            $ultima = fn ($tipos) => $mias->whereIn('tipo', (array) $tipos)->sortByDesc('fecha')->first();
            $anio = $mias->where('tipo', 'capacitacion')->filter(fn ($x) => $x->fecha->year === now()->year);
            $pend = array_filter([
                $ultima('induccion') ? null : 'Sin inducción',
                $t->alturas_certificado_vence?->isPast() ? 'Curso de alturas vencido' : null,
                $t->examen_medico_vence?->isPast() ? 'Examen médico vencido' : null,
                ...$mias->filter(fn ($x) => $x->vence?->isPast() && ! in_array($x->tipo, Formacion::ALTURAS, true))->map(fn ($x) => Formacion::TIPOS[$x->tipo].' vencido')->all(),
            ]);

            return [$t->nombre, $t->cedula, $t->cargo, $fecha($ultima('induccion')?->fecha), $fecha($ultima('reinduccion')?->fecha),
                $fecha($t->alturas_certificado_vence), $fecha($t->examen_medico_vence), $fecha($t->licencia_vence),
                $anio->count(), $anio->sum('horas'), implode('; ', array_unique($pend)) ?: 'Al día'];
        });

        return Exportar::listado($formato, 'Perfil de formación por trabajador', ['Consolidado' => [
            ['Trabajador', 'Cédula', 'Cargo', 'Inducción', 'Última reinducción', 'Alturas vence', 'Examen médico vence', 'Licencia vence', 'Capacitaciones '.now()->year, 'Horas '.now()->year, 'Pendientes'],
            $filas->all(),
        ]], 'FT-SST-MFC');
    }
}
