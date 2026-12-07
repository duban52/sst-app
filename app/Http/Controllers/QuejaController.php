<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Models\ComiteMiembro;
use App\Models\Queja;
use App\Support\Exportar;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Quejas de convivencia laboral (Res. 3461 de 2025): por escrito y con nombre; solo las ven los miembros vigentes del comité.
 * Plazos del art. 6: dar trámite en 5 días calendario y terminar el procedimiento en máximo 65.
 */
class QuejaController extends Controller
{
    public function create()
    {
        return view('quejas.form');
    }

    public function store(Request $request)
    {
        $datos = $request->validate(['involucrados' => 'required|string|max:500', 'descripcion' => 'required|string|max:5000']);
        $q = Queja::create($datos + ['user_id' => $request->user()->id]);
        Bitacora::log('queja_recibida', $q); // sin detalle: el contenido solo lo ve el comité

        return redirect()->route('inicio')->with('ok', 'Tu queja llegó al comité de convivencia. Es confidencial.');
    }

    public function index(Request $request)
    {
        $this->soloComite($request);

        return view('quejas.index', ['quejas' => Queja::with('user')->latest()->get()]);
    }

    public function update(Request $request, Queja $queja)
    {
        $this->soloComite($request);
        $datos = $request->validate(['estado' => ['required', Rule::in(array_keys(Queja::ESTADOS))], 'seguimiento' => 'nullable|required_if:estado,cerrada|string|max:5000']);
        $queja->update($datos + ['cerrada_at' => $datos['estado'] === 'cerrada' ? ($queja->cerrada_at ?? now()) : null]);
        Bitacora::log('queja_actualizada', $queja);

        return back()->with('ok', 'Queja actualizada.');
    }

    public function exportar(Request $request, string $formato)
    {
        $this->soloComite($request);

        return Exportar::listado($formato, 'Quejas de convivencia', ['Quejas' => [
            ['No.', 'Recibida', 'Presentada por', 'Involucrados', 'Descripción', 'Estado', 'Seguimiento', 'Cerrada'],
            Queja::with('user')->latest()->get()->map(fn ($q) => [$q->id, $q->created_at, $q->user?->name, $q->involucrados, $q->descripcion,
                Queja::ESTADOS[$q->estado], $q->seguimiento, $q->cerrada_at])->all(),
        ]], 'FT-SST-CCL');
    }

    private function soloComite(Request $request): void
    {
        abort_unless(ComiteMiembro::esMiembro($request->user(), 'convivencia'), 403, 'Solo el comité de convivencia ve las quejas.');
    }
}
