<?php

namespace App\Http\Controllers;

use App\Models\MensajeEntrega;
use App\Models\Mensaje;
use App\Support\Exportar;
use Illuminate\Http\Request;

class MensajeController extends Controller
{
    /** La persona confirma que leyó el mensaje. */
    public function leido(Request $request, MensajeEntrega $entrega)
    {
        abort_unless($entrega->user_id === $request->user()->id, 403);
        $entrega->leido_at ??= now();
        $entrega->save();

        return back();
    }

    /** Evidencia de divulgación: a cuántas y a cuáles personas llegó cada mensaje en el período. */
    public function entregas(Request $request, string $formato)
    {
        $desde = $request->date('desde') ?? now()->startOfMonth();
        $hasta = ($request->date('hasta') ?? now())->endOfDay();
        $e = MensajeEntrega::whereBetween('entregado_at', [$desde, $hasta])->with(['mensaje', 'user.trabajador'])->orderBy('entregado_at')->get();
        $origen = fn ($x) => $x->origen === 'programado' ? 'Recordatorio programado' : 'Al terminar '.($x->registro_id ? "el formato {$x->origen} #{$x->registro_id}" : $x->origen);

        return Exportar::listado($formato, 'Entregas de mensajes de autocuidado del '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y'), [
            'Resumen' => [['Mensaje', 'Política o programa', 'Tipo', 'Entregas', 'Personas', 'Confirmadas'],
                $e->groupBy('mensaje_id')->map(fn ($g) => [$g->first()->mensaje->titulo, $g->first()->mensaje->politica, Mensaje::TIPOS[$g->first()->mensaje->tipo],
                    $g->count(), $g->unique('user_id')->count(), $g->whereNotNull('leido_at')->count()])->values()->all()],
            'Entregas' => [['Fecha', 'Persona', 'Cédula', 'Cargo', 'Mensaje', 'Política o programa', 'Origen', 'Confirmado'],
                $e->map(fn ($x) => [$x->entregado_at->format('d/m/Y H:i'), $x->user->name, $x->user->trabajador?->cedula, $x->user->trabajador?->cargo,
                    $x->mensaje->titulo, $x->mensaje->politica, $origen($x), $x->leido_at?->format('d/m/Y H:i') ?? 'No'])->all()],
        ], 'FT-SST-MSJ');
    }
}
