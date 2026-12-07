<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use App\Support\Exportar;
use App\Support\Tenant;
use Illuminate\Http\Request;

/** Bitácora de quién creó, cambió, firmó o descargó qué. SST ve la de su empresa; el superadministrador puede ver la de todas. */
class BitacoraController extends Controller
{
    public function index(Request $request)
    {
        return view('bitacora', ['filas' => $this->consulta($request)->paginate(50)->withQueryString(), 'global' => $this->global($request)]);
    }

    public function exportar(Request $request, string $formato)
    {
        $filas = $this->consulta($request)->limit(5000)->get()->map(fn ($b) => [$b->created_at, $b->empresa?->nombre, $b->user?->name, $b->user?->email,
            $b->accion, $b->modelo ? "{$b->modelo} #{$b->modelo_id}" : '', $b->ip]);

        return Exportar::listado($formato, 'Bitácora', ['Bitácora' => [['Fecha', 'Empresa', 'Usuario', 'Correo', 'Acción', 'Registro', 'IP'], $filas->all()]], 'FT-SST-BIT');
    }

    private function consulta(Request $request)
    {
        return Bitacora::with(['user:id,name,email', 'empresa:id,nombre'])
            ->when(! $this->global($request), fn ($q) => $q->where('empresa_id', Tenant::id()))
            ->when($request->query('q'), fn ($q, $t) => $q->where('accion', 'like', '%'.str_replace(['%', '_'], '', $t).'%'))
            ->when($request->query('desde'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->query('hasta'), fn ($q, $h) => $q->whereDate('created_at', '<=', $h))
            ->latest('id');
    }

    private function global(Request $request): bool
    {
        return $request->boolean('global') && $request->user()->rol === 'superadmin';
    }
}
