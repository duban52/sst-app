<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Registro;
use App\Models\Trabajador;
use App\Models\User;
use App\Models\Vehiculo;
use App\Notifications\VencimientosProximos;
use App\Support\Formato;
use App\Support\PlantillasBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Varias licencias de conducción por trabajador: categoría y vencimiento por cada una (pedido de Arley, 2026-12-14). */
class LicenciasTest extends TestCase
{
    use RefreshDatabase;

    private const FIRMA = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private function escenario(array $licencias): array
    {
        $empresa = Empresa::create(['nombre' => 'Empresa L', 'nit' => '9', 'clase_riesgo' => 4]);
        $user = User::create(['empresa_id' => $empresa->id, 'name' => 'Ana', 'email' => 'ana@x.test', 'rol' => 'operativo', 'password' => 'Clave.12345']);
        $t = new Trabajador(['cedula' => '109', 'nombre' => 'Ana', 'arl' => 'SURA', 'licencias' => $licencias,
            'alturas_certificado_vence' => now()->addYear()->toDateString(), 'activo' => true]);
        $t->forceFill(['empresa_id' => $empresa->id, 'user_id' => $user->id, 'apto_alturas' => true])->save();
        $moto = new Vehiculo(['tipo' => 'moto', 'placa' => 'AAA19A', 'kilometraje' => 1000, 'conductor_id' => $t->id, 'cilindraje' => 150,
            'soat_vence' => now()->addYear()->toDateString(), 'tecnomecanica_vence' => now()->addYear()->toDateString(), 'activo' => true]);
        $moto->empresa_id = $empresa->id;
        $moto->save();

        return [$empresa, $user, $t, $moto];
    }

    private function preopMoto(Vehiculo $moto): array
    {
        $r = [];
        foreach (Formato::campos(PlantillasBase::moto()) as $c) {
            if (isset($c['opciones'])) {
                $r[$c['id']] = $c['opciones'][0];
            }
        }
        $r['apto_salud'] = 'Si';

        return ['vehiculo_id' => $moto->id, 'kilometraje' => 1100, 'firma' => self::FIRMA, 'r' => $r];
    }

    public function test_el_formulario_guarda_varias_licencias_y_el_resumen(): void
    {
        [$empresa, , $t] = $this->escenario([]);
        $admin = User::create(['empresa_id' => $empresa->id, 'name' => 'Admin', 'email' => 'adm@x.test', 'rol' => 'admin_sst', 'password' => 'Clave.12345']);

        $this->actingAs($admin)->get(route('trabajadores.edit', $t))->assertOk()->assertSee('+ Agregar licencia');
        $this->actingAs($admin)->put(route('trabajadores.update', $t), [
            'cedula' => '109', 'nombre' => 'Ana', 'activo' => 1,
            'licencias' => [
                ['categoria' => 'C1', 'vence' => '2029-03-01'],
                ['categoria' => 'A2', 'vence' => '2034-05-10'],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $t->refresh();
        $this->assertSame(['A2', 'C1'], array_column($t->licencias, 'categoria'));
        $this->assertSame('A2, C1', $t->licencia_categoria);
        $this->assertSame('2029-03-01', $t->licencia_vence->toDateString());
        $this->assertSame('A2 vence 10/05/2034; C1 vence 01/03/2029', $t->licenciasTexto());
        $this->actingAs($admin)->get(route('trabajadores.edit', $t))->assertSee('2034-05-10');

        // Categoría repetida o vacía no pasa.
        $this->actingAs($admin)->put(route('trabajadores.update', $t), ['cedula' => '109', 'nombre' => 'Ana',
            'licencias' => [['categoria' => 'B1'], ['categoria' => 'B1']]])->assertSessionHasErrors('licencias.1.categoria');

        // Sin licencias: no conduce.
        $this->actingAs($admin)->put(route('trabajadores.update', $t), ['cedula' => '109', 'nombre' => 'Ana', 'activo' => 1])->assertSessionHasNoErrors();
        $t->refresh();
        $this->assertNull($t->licencias);
        $this->assertNull($t->licencia_categoria);
        $this->assertNull($t->licencia_vence);
    }

    public function test_preoperacional_mira_la_licencia_de_la_categoria_del_vehiculo(): void
    {
        // La de carro venció, la de moto está vigente: puede hacer el preoperacional de la moto.
        [, $user, $t, $moto] = $this->escenario([
            ['categoria' => 'A2', 'vence' => now()->addYears(5)->toDateString()],
            ['categoria' => 'B1', 'vence' => now()->subDay()->toDateString()],
        ]);
        $this->assertSame(['Licencia de conducción B1'], $t->vencidos());
        $this->actingAs($user)->get(route('registros.create', ['preop_moto', 'vehiculo' => $moto->id]))->assertOk()->assertSee('Licencia A2')->assertDontSee('Licencia B1');
        $this->actingAs($user)->post(route('registros.store', 'preop_moto'), $this->preopMoto($moto))->assertRedirect();
        $this->assertSame('apto', Registro::latest('id')->first()->resultado);

        // Solo con licencia de carro, la moto queda no apta.
        $t->update(['licencias' => [['categoria' => 'B1', 'vence' => now()->addYears(5)->toDateString()]]]);
        $this->actingAs($user->fresh())->post(route('registros.store', 'preop_moto'), $this->preopMoto($moto->fresh()))->assertRedirect();
        $r = Registro::latest('id')->first();
        $this->assertSame('no_apto', $r->resultado);
        $this->assertSame('No habilita', collect($r->alertas)->firstWhere('campo', 'licencia')['valor']);

        // Con la de moto vencida, también.
        $t->update(['licencias' => [['categoria' => 'A2', 'vence' => now()->subDays(2)->toDateString()]]]);
        $this->actingAs($user->fresh())->post(route('registros.store', 'preop_moto'), $this->preopMoto($moto->fresh()))->assertRedirect();
        $this->assertSame('Vencida', collect(Registro::latest('id')->first()->alertas)->firstWhere('campo', 'licencia')['valor']);
    }

    public function test_cada_licencia_avisa_su_propio_vencimiento(): void
    {
        Notification::fake();
        [, $user] = $this->escenario([
            ['categoria' => 'A2', 'vence' => today()->addDays(30)->toDateString()],
            ['categoria' => 'C1', 'vence' => today()->addDays(15)->toDateString()],
        ]);
        $this->artisan('sst:alertas')->assertSuccessful();
        Notification::assertSentTo($user, VencimientosProximos::class,
            fn ($n) => collect($n->items)->pluck('doc')->sort()->values()->all() === ['Licencia de conducción A2', 'Licencia de conducción C1']);
    }
}
