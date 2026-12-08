<?php

namespace App\Console\Commands;

use App\Models\Empresa;
use App\Models\Trabajador;
use App\Models\User;
use App\Models\Vehiculo;
use App\Notifications\VencimientosProximos;
use Illuminate\Console\Command;

/** Corre a diario: avisa por correo lo que vence en 30, 15, 7 o 1 día, o vence hoy. */
class AlertasVencimientos extends Command
{
    protected $signature = 'sst:alertas';

    protected $description = 'Envía por correo los vencimientos de documentos de trabajadores y vehículos';

    public const AVISOS = [30, 15, 7, 1, 0];

    public function handle(): int
    {
        $enviados = 0;
        foreach (Empresa::where('activo', true)->get() as $empresa) {
            $items = collect();
            $trabajadores = Trabajador::withoutGlobalScopes()->where('empresa_id', $empresa->id)->where('activo', true)->with('user')->get();
            foreach ($trabajadores as $t) {
                foreach (Trabajador::DOCUMENTOS as $campo => $label) {
                    $items->push(...$this->aviso($t->$campo, $t->nombre, $label, $t->user));
                }
            }
            foreach (Vehiculo::withoutGlobalScopes()->where('empresa_id', $empresa->id)->where('activo', true)->with('conductor.user')->get() as $v) {
                foreach (Vehiculo::DOCUMENTOS as $campo => $label) {
                    $items->push(...$this->aviso($v->$campo, $v->placa, $label, $v->conductor?->user));
                }
            }
            foreach (\App\Models\ResponsableSst::withoutGlobalScopes()->where('empresa_id', $empresa->id)->where('estado', 'activo')->with('trabajador.user')->get() as $r) {
                $items->push(...$this->aviso($r->licencia_vence, $r->trabajador->nombre, 'Licencia en SST del responsable del SG-SST', $r->trabajador->user));
                $items->push(...$this->aviso($r->actualizacion_vence, $r->trabajador->nombre, 'Actualización de 20 horas del curso SG-SST', $r->trabajador->user));
            }
            foreach (\App\Models\Formacion::withoutGlobalScopes()->whereNull('deleted_at')->where('empresa_id', $empresa->id)->whereNotNull('vence')
                ->whereNotIn('tipo', \App\Models\Formacion::ALTURAS)->with('trabajador.user')->get() as $x) {
                $items->push(...$this->aviso($x->vence, $x->trabajador->nombre, \App\Models\Formacion::TIPOS[$x->tipo].($x->nombre ? ": {$x->nombre}" : ''), $x->trabajador->user));
            }
            if ($items->isEmpty()) {
                continue;
            }

            $responsables = User::where('empresa_id', $empresa->id)->where('activo', true)->whereIn('rol', ['admin_sst', 'supervisor'])->get();
            foreach ($responsables as $u) {
                $u->notify(new VencimientosProximos($empresa->nombre, $items->all()));
                $enviados++;
            }
            // Cada trabajador recibe además lo suyo (su licencia, el SOAT de la moto que maneja…).
            foreach ($items->whereNotNull('user')->groupBy(fn ($i) => $i['user']->id) as $propios) {
                $u = $propios->first()['user'];
                if ($u->activo && ! $responsables->contains($u)) {
                    $u->notify(new VencimientosProximos($empresa->nombre, $propios->all()));
                    $enviados++;
                }
            }
        }
        $this->info("Correos enviados: $enviados");

        return self::SUCCESS;
    }

    private function aviso($fecha, string $quien, string $doc, ?User $user): array
    {
        if (! $fecha) {
            return [];
        }
        $dias = (int) today()->diffInDays($fecha, false);

        return in_array($dias, self::AVISOS, true) ? [compact('quien', 'doc', 'fecha', 'dias', 'user')] : [];
    }
}
