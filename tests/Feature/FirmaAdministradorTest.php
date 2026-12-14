<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Trabajador;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** El administrador SST creado junto con la empresa no es trabajador: igual debe poder registrar su firma. */
class FirmaAdministradorTest extends TestCase
{
    use RefreshDatabase;

    private const FIRMA = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private function admin(): User
    {
        $empresa = Empresa::create(['nombre' => 'Empresa 1', 'nit' => '1', 'clase_riesgo' => 4]);

        return User::create(['empresa_id' => $empresa->id, 'name' => 'Ana Admin', 'email' => 'ana@x.test', 'password' => 'Clave.Segura.2026', 'rol' => 'admin_sst'])->fresh();
    }

    public function test_admin_sin_trabajador_ve_la_firma_y_al_guardarla_queda_vinculado(): void
    {
        Storage::fake();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('perfil'))->assertOk()->assertSee('Mi firma registrada')->assertSee('name="cedula"', false);

        $this->actingAs($admin)->post(route('perfil.firma'), ['firma' => self::FIRMA])->assertSessionHasErrors('cedula');
        $this->assertNull($admin->fresh()->trabajador);

        $this->actingAs($admin)->post(route('perfil.firma'), ['firma' => self::FIRMA, 'cedula' => '1.020.304', 'cargo' => 'Coordinadora SST'])
            ->assertSessionHas('ok');
        $t = $admin->fresh()->trabajador;
        $this->assertSame('1020304', $t->cedula);
        $this->assertSame('Ana Admin', $t->nombre);
        $this->assertSame($admin->empresa_id, $t->empresa_id);
        Storage::assertExists($t->firma_path);

        $this->actingAs($admin)->get(route('perfil'))->assertOk()->assertDontSee('name="cedula"', false)->assertSee('Reemplazar firma');
        $this->actingAs($admin)->get(route('perfil.firma.ver'))->assertOk();
    }

    public function test_se_vincula_al_trabajador_existente_y_no_al_de_otro_usuario(): void
    {
        Storage::fake();
        $admin = $this->admin();
        $this->actingAs($admin);
        $libre = Trabajador::create(['cedula' => '555', 'nombre' => 'Ana María Admin', 'cargo' => 'Profesional SST']);
        $otro = User::create(['empresa_id' => $admin->empresa_id, 'name' => 'Otro', 'email' => 'otro@x.test', 'password' => 'Clave.Segura.2026', 'rol' => 'operativo']);
        $ocupado = Trabajador::create(['cedula' => '777', 'nombre' => 'Otro']);
        $ocupado->forceFill(['user_id' => $otro->id])->save();

        $this->post(route('perfil.firma'), ['firma' => self::FIRMA, 'cedula' => '777'])->assertSessionHasErrors('cedula');
        $this->assertNull($admin->fresh()->trabajador);

        $this->post(route('perfil.firma'), ['firma' => self::FIRMA, 'cedula' => '555'])->assertSessionHas('ok');
        $this->assertSame($libre->id, $admin->fresh()->trabajador->id);
        $this->assertSame(2, Trabajador::count());
    }

    public function test_trabajadores_vincula_el_usuario_existente_sin_trabajador(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('trabajadores.store'), [
            'cedula' => '999', 'nombre' => 'Ana Admin', 'cargo' => 'Coordinadora SST', 'activo' => '1',
            'acceso' => '1', 'email' => 'ana@x.test', 'rol' => 'admin_sst',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('999', $admin->fresh()->trabajador->cedula);
        $this->assertSame(1, User::count());
    }

    public function test_trabajadores_lista_usuarios_sin_ficha_y_precarga_el_formulario(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('trabajadores.index'))->assertOk()
            ->assertSee('Usuarios sin ficha de trabajador')->assertSee('ana@x.test')->assertSee(route('trabajadores.create', ['usuario' => $admin->id]), false);
        $this->actingAs($admin)->get(route('trabajadores.create', ['usuario' => $admin->id]))->assertOk()
            ->assertSee('value="Ana Admin"', false)->assertSee('value="ana@x.test"', false);

        $this->actingAs($admin);
        Trabajador::create(['cedula' => '1', 'nombre' => 'Ana Admin'])->forceFill(['user_id' => $admin->id])->save();
        $this->get(route('trabajadores.index'))->assertOk()->assertDontSee('Usuarios sin ficha de trabajador');
    }
}
