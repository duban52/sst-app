<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Incapacidad;
use App\Models\Registro;
use App\Models\Trabajador;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\Cumplimiento;
use App\Support\Festivos;
use App\Support\Formato;
use App\Support\PlantillasBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportesTest extends TestCase
{
    use RefreshDatabase;

    private const FIRMA = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private function empresa(string $nit = '1'): Empresa
    {
        return Empresa::create(['nombre' => "Empresa $nit", 'nit' => $nit, 'clase_riesgo' => 4]);
    }

    private function usuario(Empresa $e, string $rol, string $email): User
    {
        return User::create(['empresa_id' => $e->id, 'name' => ucfirst($rol), 'email' => $email, 'rol' => $rol, 'password' => 'Clave.12345']);
    }

    /** Conductor operativo con moto asignada. */
    private function conductor(Empresa $e, string $nombre, string $placa): array
    {
        $u = $this->usuario($e, 'operativo', strtolower($placa).'@x.test');
        $t = new Trabajador(['cedula' => '10'.$placa, 'nombre' => $nombre, 'arl' => 'SURA', 'activo' => true]);
        $t->forceFill(['empresa_id' => $e->id, 'user_id' => $u->id])->save();
        $v = new Vehiculo(['tipo' => 'moto', 'placa' => $placa, 'kilometraje' => 1000, 'conductor_id' => $t->id,
            'soat_vence' => now()->addYear()->toDateString(), 'tecnomecanica_vence' => now()->addYear()->toDateString(), 'activo' => true]);
        $v->empresa_id = $e->id;
        $v->save();

        return [$u, $t, $v];
    }

    private function preop(User $u, Vehiculo $v, int $km, array $cambios = []): void
    {
        $r = [];
        foreach (Formato::campos(PlantillasBase::moto()) as $c) {
            if (isset($c['opciones'])) {
                $r[$c['id']] = $c['opciones'][0];
            }
        }
        $r['apto_salud'] = 'Si';
        $this->actingAs($u)->post(route('registros.store', 'preop_moto'), ['vehiculo_id' => $v->id, 'kilometraje' => $km, 'firma' => self::FIRMA, 'r' => array_merge($r, $cambios)])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_festivos_de_colombia(): void
    {
        $f = Festivos::del(2026);
        $this->assertArrayHasKey('2026-12-08', $f);   // Inmaculada Concepción (fijo)
        $this->assertArrayHasKey('2026-03-23', $f);   // San José, trasladado al lunes
        $this->assertArrayHasKey('2026-04-03', $f);   // Viernes Santo
        $this->assertArrayHasKey('2026-06-08', $f);   // Corpus Christi
        $this->assertCount(18, $f);
        $this->assertSame('2025-04-20', Festivos::pascua(2025)->toDateString());
    }

    public function test_cumplimiento_del_preoperacional_por_dia(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 07:00'));
        $e = $this->empresa();
        $admin = $this->usuario($e, 'admin_sst', 'sst@x.test');
        [$u, $t, $moto] = $this->conductor($e, 'Pedro Pérez', 'ABC12D');
        [, $t2] = $this->conductor($e, 'Zoe Ruiz', 'XYZ98E');

        $this->preop($u, $moto, 1100);                                     // mar 1
        $this->travelTo(Carbon::parse('2026-12-02 07:00'));
        $this->preop($u, $moto, 1200);                                     // mié 2
        $this->travelTo(Carbon::parse('2026-12-04 07:00'));
        $this->preop($u, $moto, 1300, ['freno_delantero' => 'Malo', 'freno_delantero__obs' => 'Sin pastillas']); // vie 4, no apto
        Incapacidad::create(['trabajador_id' => $t->id, 'origen' => 'enfermedad_general', 'desde' => '2026-12-03', 'hasta' => '2026-12-03', 'dias' => 1, 'registrado_por' => $admin->id]);
        $this->travelTo(Carbon::parse('2026-12-09 10:00'));                // mié 9: hoy, aún sin llenar

        $this->actingAs($admin);
        $d = Cumplimiento::preoperacional(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-09'));
        $pedro = $d['filas']->firstWhere('trabajador.id', $t->id);
        $this->assertSame('ok', $pedro['dias']['2026-12-01']);
        $this->assertSame('incapacidad', $pedro['dias']['2026-12-03']);
        $this->assertSame('no_apto', $pedro['dias']['2026-12-04']);
        $this->assertSame('no_laboral', $pedro['dias']['2026-12-06']); // domingo
        $this->assertSame('no_laboral', $pedro['dias']['2026-12-08']); // festivo
        $this->assertSame('hoy', $pedro['dias']['2026-12-09']);
        // Días exigidos: 1, 2, 4 (hechos) + 5 y 7 (faltas).
        $this->assertSame([5, 3, 2, 1, 1], [$pedro['exigidos'], $pedro['cumplidos'], $pedro['faltas'], $pedro['justificados'], $pedro['no_aptos']]);
        $this->assertSame(60.0, $pedro['pct']);
        $this->assertSame(['2026-12-05', '2026-12-07'], $d['detalle']->where('trabajador.id', $t->id)->map(fn ($x) => $x['fecha']->toDateString())->values()->all());
        // Zoe no llenó ninguno: 7 días hábiles (1 a 7, sin domingo ni festivo; hoy no cuenta).
        $this->assertSame(6, $d['filas']->firstWhere('trabajador.id', $t2->id)['faltas']);

        // Lunes a viernes y festivos exigidos.
        $d2 = Cumplimiento::preoperacional(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-09'), ['jornada' => 'lun-vie', 'festivos' => false]);
        $this->assertSame(['2026-12-07', '2026-12-08'], $d2['detalle']->where('trabajador.id', $t->id)->map(fn ($x) => $x['fecha']->toDateString())->values()->all());

        $q = ['desde' => '2026-12-01', 'hasta' => '2026-12-09'];
        $this->get(route('reportes.index', $q))->assertOk()->assertSee('Pedro Pérez')->assertSee('ABC12D')->assertSee('Días sin preoperacional (8)');
        $excel = $this->get(route('reportes.exportar', ['preoperacional', 'excel'] + $q));
        $excel->assertOk();
        $this->assertStringContainsString('.xlsx', $excel->headers->get('content-disposition'));
        $pdf = $this->get(route('reportes.exportar', ['preoperacional', 'pdf'] + $q));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');

        // Pendientes: el NO APTO aparece; actividad: Pedro con 3 preoperacionales.
        $this->get(route('reportes.index', ['pendientes'] + $q))->assertOk()->assertSee('NO APTO')->assertSee('Sin pastillas');
        $act = Cumplimiento::actividad(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-09'));
        $this->assertSame(3, $act['filas']->firstWhere('trabajador.id', $t->id)['conteo']['preop']);
        $this->assertSame(0, $act['filas']->firstWhere('trabajador.id', $t2->id)['total']);
        foreach (['actividad', 'pendientes'] as $rep) {
            foreach (['excel', 'pdf'] as $fmt) {
                $this->get(route('reportes.exportar', [$rep, $fmt] + $q))->assertOk();
            }
        }
    }

    public function test_quien_ve_los_reportes(): void
    {
        $e = $this->empresa();
        [$operativo] = $this->conductor($e, 'Pedro', 'ABC12D');
        $this->actingAs($operativo)->get(route('reportes.index'))->assertForbidden();
        $this->actingAs($operativo)->get(route('reportes.exportar', ['preoperacional', 'excel']))->assertForbidden();

        $gh = $this->usuario($e, 'gestion_humana', 'gh@x.test');
        $this->actingAs($gh)->get(route('reportes.index'))->assertOk()->assertSee('Pedro');
        $this->actingAs($gh)->get(route('reportes.index', 'pendientes'))->assertForbidden();
        $this->actingAs($gh)->get(route('reportes.exportar', ['actividad', 'excel']))->assertForbidden();

        foreach (['gerencia', 'supervisor', 'auditor'] as $rol) {
            $u = $this->usuario($e, $rol, "$rol@x.test");
            $this->actingAs($u)->get(route('reportes.index', 'pendientes'))->assertOk();
            $this->actingAs($u)->get(route('inicio'))->assertSee('Reportes de cumplimiento');
        }

        // Multiempresa: el gerente de otra empresa no ve los conductores de esta.
        $otra = $this->empresa('2');
        $this->actingAs($this->usuario($otra, 'gerencia', 'g2@x.test'))->get(route('reportes.index'))->assertOk()->assertDontSee('ABC12D');
    }
}
