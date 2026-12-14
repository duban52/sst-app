<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\HoraExtra;
use App\Models\Trabajador;
use App\Support\Novedades;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Registro de horas extra. Las registran y aprueban gerencia, SST, supervisores y gestión humana (todos menos
 * los técnicos); el auditor solo consulta. Lo aprobado pasa al reporte de novedades de nómina.
 */
class HoraExtraController extends Controller
{
    public function index(Request $request)
    {
        [$desde, $hasta] = Novedades::rango($request->query('desde'), $request->query('hasta'));
        $f = $request->validate([
            'trabajador' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::in(array_keys(HoraExtra::ESTADOS))],
        ]);
        $horas = HoraExtra::with(['trabajador', 'user', 'aprobador'])
            ->whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])
            ->when($f['trabajador'] ?? null, fn ($q, $t) => $q->where('trabajador_id', $t))
            ->when($f['estado'] ?? null, fn ($q, $e) => $q->where('estado', $e))
            ->orderByDesc('fecha')->orderBy('hora_inicio')->get();

        return view('horas-extra.index', [
            'horas' => $horas, 'desde' => $desde, 'hasta' => $hasta, 'filtros' => $f,
            'trabajadores' => Trabajador::orderBy('nombre')->pluck('nombre', 'id'),
            'puede' => $request->user()->esRol(...HoraExtra::ROLES),
        ]);
    }

    public function create(Request $request)
    {
        $h = new HoraExtra(['fecha' => today(), 'actividad' => '']);

        return $this->formulario($h, (array) $request->query('trabajadores', []));
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request, true);
        $creadas = 0;
        foreach (array_unique($datos['trabajadores']) as $tid) {
            $h = new HoraExtra(collect($datos)->except('trabajadores')->all() + ['trabajador_id' => (int) $tid]);
            $h->user_id = $request->user()->id;
            $this->revisarCruce($h, 'trabajadores');
            $h->calcular()->save();
            Bitacora::log('hora_extra_creada', $h, ['horas' => $h->horas]);
            $creadas++;
        }

        return redirect()->route('horas-extra.index', $this->periodoDe(Carbon::parse($datos['fecha'])))
            ->with('ok', $creadas === 1 ? 'Hora extra registrada. Queda pendiente de aprobación.' : "$creadas registros de horas extra creados. Quedan pendientes de aprobación.");
    }

    public function edit(HoraExtra $horaExtra)
    {
        abort_unless($horaExtra->editable(), 403, 'Las horas extra aprobadas no se pueden editar.');

        return $this->formulario($horaExtra);
    }

    public function update(Request $request, HoraExtra $horaExtra)
    {
        abort_unless($horaExtra->editable(), 403, 'Las horas extra aprobadas no se pueden editar.');
        $datos = $this->validar($request, false);
        $horaExtra->fill($datos + ['estado' => 'pendiente', 'motivo_rechazo' => null]);
        $this->revisarCruce($horaExtra, 'trabajador_id');
        $horaExtra->calcular()->save();
        Bitacora::log('hora_extra_actualizada', $horaExtra, ['horas' => $horaExtra->horas]);

        return redirect()->route('horas-extra.index', $this->periodoDe($horaExtra->fecha))->with('ok', 'Hora extra actualizada. Queda pendiente de aprobación.');
    }

    public function destroy(HoraExtra $horaExtra)
    {
        abort_unless($horaExtra->editable(), 403, 'Las horas extra aprobadas no se pueden eliminar.');
        $horaExtra->delete();
        Bitacora::log('hora_extra_eliminada', $horaExtra);

        return back()->with('ok', 'Registro de horas extra eliminado.');
    }

    /** Aprueba una o varias (las marcadas en el listado). */
    public function aprobar(Request $request)
    {
        $ids = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer'], ['ids.required' => 'Marca al menos un registro para aprobar.'])['ids'];
        $n = 0;
        foreach (HoraExtra::whereIn('id', $ids)->where('estado', '!=', 'aprobada')->get() as $h) {
            $h->update(['estado' => 'aprobada', 'aprobado_por' => $request->user()->id, 'aprobado_at' => now(), 'motivo_rechazo' => null]);
            Bitacora::log('hora_extra_aprobada', $h);
            $n++;
        }

        return back()->with('ok', $n === 1 ? '1 registro aprobado.' : "$n registros aprobados.");
    }

    public function rechazar(Request $request, HoraExtra $horaExtra)
    {
        $motivo = $request->validate(['motivo' => 'required|string|max:500'], [], ['motivo' => 'motivo del rechazo'])['motivo'];
        $horaExtra->update(['estado' => 'rechazada', 'motivo_rechazo' => $motivo, 'aprobado_por' => $request->user()->id, 'aprobado_at' => now()]);
        Bitacora::log('hora_extra_rechazada', $horaExtra, ['motivo' => $motivo]);

        return back()->with('ok', 'Registro rechazado.');
    }

    /** Devuelve a pendiente una hora extra aprobada, para corregirla. */
    public function reabrir(HoraExtra $horaExtra)
    {
        $horaExtra->update(['estado' => 'pendiente', 'aprobado_por' => null, 'aprobado_at' => null]);
        Bitacora::log('hora_extra_reabierta', $horaExtra);

        return back()->with('ok', 'El registro volvió a pendiente: ya se puede editar.');
    }

    private function formulario(HoraExtra $h, array $marcados = [])
    {
        return view('horas-extra.form', [
            'h' => $h,
            'marcados' => array_map('intval', $marcados),
            'trabajadores' => Trabajador::where('activo', true)->orWhere('id', $h->trabajador_id)->orderBy('nombre')->get(),
            'actividades' => HoraExtra::where('created_at', '>=', now()->subMonths(2))->latest()->pluck('actividad')->unique()->take(15)->values(),
        ]);
    }

    private function validar(Request $request, bool $varios): array
    {
        $existe = Rule::exists('trabajadores', 'id')->where('empresa_id', Tenant::id());
        $reglas = [
            'fecha' => ['required', 'date', 'before_or_equal:'.today()->addDays(31)->toDateString(), 'after_or_equal:'.today()->subYear()->toDateString()],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'hora_fin' => ['required', 'date_format:H:i', 'different:hora_inicio'],
            'actividad' => ['required', 'string', 'max:300'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ] + ($varios
            ? ['trabajadores' => ['required', 'array', 'min:1', 'max:60'], 'trabajadores.*' => ['integer', $existe]]
            : ['trabajador_id' => ['required', 'integer', $existe]]);

        return $request->validate($reglas, [
            'trabajadores.required' => 'Elige al menos un trabajador.',
            'hora_fin.different' => 'La hora final debe ser distinta de la inicial.',
        ], ['trabajador_id' => 'trabajador', 'hora_inicio' => 'hora de inicio', 'hora_fin' => 'hora final', 'actividad' => 'actividad realizada']);
    }

    /** Un trabajador no puede tener dos turnos de horas extra que se crucen. */
    private function revisarCruce(HoraExtra $h, string $campo): void
    {
        $ini = $h->fecha->copy()->setTimeFromTimeString($h->hora_inicio);
        $fin = $h->fecha->copy()->setTimeFromTimeString($h->hora_fin);
        if ($fin->lte($ini)) {
            $fin->addDay();
        }
        $otras = HoraExtra::where('trabajador_id', $h->trabajador_id)->where('estado', '!=', 'rechazada')
            ->whereBetween('fecha', [$h->fecha->copy()->subDay()->toDateString(), $h->fecha->copy()->addDay()->toDateString()])
            ->when($h->exists, fn ($q) => $q->where('id', '!=', $h->id))->get();
        foreach ($otras as $o) {
            $oi = $o->fecha->copy()->setTimeFromTimeString($o->hora_inicio);
            $of = $o->fecha->copy()->setTimeFromTimeString($o->hora_fin);
            if ($of->lte($oi)) {
                $of->addDay();
            }
            if ($ini->lt($of) && $oi->lt($fin)) {
                throw ValidationException::withMessages([$campo => $h->trabajador->nombre.' ya tiene horas extra registradas el '.$o->fecha->format('d/m/Y').' de '.$o->hora_inicio.' a '.$o->hora_fin.'.']);
            }
        }
    }

    private function periodoDe(Carbon $dia): array
    {
        [$d, $h] = Novedades::quincena($dia);

        return ['desde' => $d->toDateString(), 'hasta' => $h->toDateString()];
    }
}
