<?php

namespace App\Http\Controllers;

use App\Models\Firma;
use App\Models\Registro;
use App\Models\Trabajador;
use App\Models\Vehiculo;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $yo = $user->trabajador;

        $misFirmas = $yo
            ? Firma::with('registro')->where('trabajador_id', $yo->id)->whereNull('firmado_at')
                ->whereHas('registro', fn ($q) => $q->whereNotIn('estado', ['rechazado', 'cerrado']))->latest()->get()
            : collect();
        $misRegistros = Registro::where('user_id', $user->id)->with('vehiculo')->latest()->limit(5)->get();
        $miVehiculo = $yo ? Vehiculo::where('activo', true)->where('conductor_id', $yo->id)->get() : collect();
        $preopHoy = Registro::where('user_id', $user->id)->where('clave', 'like', 'preop_%')->whereDate('created_at', today())->exists();

        $porLeer = \App\Models\Documento::pendientesDeLeer($user)->get();
        $eventosAbiertos = $user->esRol('admin_sst') ? \App\Models\Evento::where('estado', '!=', 'cerrado')->with('trabajador')->oldest('ocurrido_at')->get() : collect();
        $datos = compact('misFirmas', 'misRegistros', 'miVehiculo', 'preopHoy', 'yo', 'porLeer', 'eventosAbiertos');

        if ($user->esRol('gerencia', 'admin_sst', 'supervisor', 'auditor')) {
            $vehiculos = Vehiculo::where('activo', true)->get();
            $preops = Registro::where('clave', 'like', 'preop_%')->whereDate('created_at', today())->get();
            $en30 = today()->addDays(30);

            $vencimientos = collect();
            foreach (Trabajador::where('activo', true)->get() as $t) {
                foreach (Trabajador::DOCUMENTOS as $campo => $label) {
                    if ($t->$campo && $t->$campo->lte($en30)) {
                        $vencimientos->push(['quien' => $t->nombre, 'doc' => $label, 'fecha' => $t->$campo, 'url' => route('trabajadores.edit', $t)]);
                    }
                }
            }
            foreach ($vehiculos as $v) {
                foreach (Vehiculo::DOCUMENTOS as $campo => $label) {
                    if ($v->$campo && $v->$campo->lte($en30)) {
                        $vencimientos->push(['quien' => $v->placa, 'doc' => $label, 'fecha' => $v->$campo, 'url' => route('vehiculos.edit', $v)]);
                    }
                }
            }

            $semana = Registro::where('created_at', '>=', today()->subDays(6))
                ->selectRaw('DATE(created_at) as dia, clave, count(*) as total')->groupBy('dia', 'clave')->get();

            $datos += [
                'vehiculosActivos' => $vehiculos->count(),
                'preopsHoy' => $preops->unique('vehiculo_id')->count(),
                'noAptosHoy' => $preops->where('resultado', 'no_apto')->load('vehiculo'),
                'pendientes' => Registro::where('estado', 'pendiente')->with('user')->latest()->get(),
                'sinFirmas' => Registro::where('estado', 'borrador')->whereNotIn('clave', ['preop_moto', 'preop_carro', 'preop_motocarro'])->count(),
                'abiertos' => Registro::where('estado', 'aprobado')->count(),
                'vencimientos' => $vencimientos->sortBy('fecha')->values(),
                'semana' => $semana,
                'trabajadoresActivos' => Trabajador::where('activo', true)->count(),
            ];
        }

        if ($user->esRol('gerencia', 'admin_sst', 'auditor') && ($meses = \App\Support\Indicadores::anio(\App\Support\Tenant::id(), now()->year))->isNotEmpty()) {
            $datos['indicadores'] = \App\Support\Indicadores::valores($meses);
        }

        return view('inicio', $datos);
    }
}
