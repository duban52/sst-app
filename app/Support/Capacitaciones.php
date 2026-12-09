<?php

namespace App\Support;

use App\Models\Actividad;
use App\Models\Formacion;
use App\Models\Registro;

/**
 * Una capacitación deja huella en todo el sistema: cada asistente que confirma con su firma queda en la matriz
 * de formación (su histórico), y cuando firma el facilitador la actividad del plan anual queda ejecutada.
 */
class Capacitaciones
{
    private const TIPOS = ['Inducción' => 'induccion', 'Reinducción' => 'reinduccion'];

    public static function sincronizar(Registro $r): void
    {
        if ($r->clave !== 'capacitacion' || $r->estado === 'rechazado') {
            return;
        }
        foreach ($r->firmas->where('rol', 'Asistente')->whereNotNull('firmado_at') as $f) {
            Formacion::firstOrCreate(['registro_id' => $r->id, 'trabajador_id' => $f->trabajador_id], [
                'tipo' => self::TIPOS[$r->valor('tipo')] ?? 'capacitacion',
                'nombre' => mb_substr(($r->esFormacionVial() ? 'PESV · ' : '').$r->valor('tema'), 0, 255),
                'entidad' => $r->valor('entidad'),
                'fecha' => $r->valor('fecha'),
                'horas' => $r->valor('duracion') === null ? null : (int) ceil((float) $r->valor('duracion')),
            ]);
        }
        if (($id = $r->valor('actividad_plan')) && $r->firmas->where('rol', 'Facilitador')->whereNotNull('firmado_at')->isNotEmpty()) {
            Actividad::whereKey($id)->where('estado', 'programada')->update([
                'estado' => 'ejecutada', 'fecha_ejecucion' => $r->valor('fecha'),
                'evidencia' => "Registro de capacitación No. {$r->id}: {$r->valor('tema')}",
            ]);
        }
    }
}
