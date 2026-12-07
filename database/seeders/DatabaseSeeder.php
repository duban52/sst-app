<?php

namespace Database\Seeders;

use App\Models\Empresa;
use App\Models\Trabajador;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Database\Seeder;

/**
 * Datos de demostración para desarrollo. Personas y placas son ficticias.
 * Contraseña de todos los usuarios demo: SEED_PASSWORD del .env (por defecto Demo.SST.2026).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $clave = env('SEED_PASSWORD', 'Demo.SST.2026');
        // Usuarios demo con la autorización de datos ya aceptada (en producción cada persona la acepta al primer ingreso).
        User::creating(fn ($u) => $u->datos_aceptados_at ??= now());

        User::create(['name' => 'Superadministrador', 'email' => 'super@sst.test', 'rol' => 'superadmin', 'password' => $clave]);

        $empresa = Empresa::create([
            'nombre' => 'INTERYA S.A.S', 'nit' => '900000000-0', 'ciudad' => 'Medellín', 'arl' => 'SURA',
            'actividad_economica' => 'Telecomunicaciones: servicios de internet y televisión', 'clase_riesgo' => 4,
        ]);
        session(['empresa_id' => $empresa->id]);

        $personas = [
            ['Laura Gómez Admin', '1000000001', 'Coordinadora SST', 'admin_sst', 'admin@sst.test'],
            ['Carlos Pérez Supervisor', '1000000002', 'Coordinador operativo', 'supervisor', 'supervisor@sst.test'],
            ['Ana Ruiz Gerente', '1000000003', 'Gerente', 'gerencia', 'gerencia@sst.test'],
            ['Juan Téllez Técnico', '1000000004', 'Técnico instalador', 'operativo', 'tecnico@sst.test'],
            ['Pedro Mejía Técnico', '1000000005', 'Técnico instalador', 'operativo', 'tecnico2@sst.test'],
            ['Andrés Mora Conductor', '1000000006', 'Conductor', 'operativo', 'conductor@sst.test'],
            ['Sofía Lara Talento Humano', '1000000008', 'Auxiliar de gestión humana', 'gestion_humana', 'gestion@sst.test'],
            ['Diego Salas Auxiliar', '1000000007', 'Auxiliar técnico', null, null],
        ];
        $t = [];
        foreach ($personas as [$nombre, $cedula, $cargo, $rol, $email]) {
            $user = $rol ? User::create(['empresa_id' => $empresa->id, 'name' => $nombre, 'email' => $email, 'rol' => $rol, 'password' => $clave]) : null;
            $trab = new Trabajador([
                'cedula' => $cedula, 'nombre' => $nombre, 'cargo' => $cargo, 'eps' => 'Sura EPS', 'afp' => 'Protección', 'arl' => 'SURA',
                'licencia_categoria' => 'A2', 'licencia_vence' => now()->addYears(3)->toDateString(),
                'examen_medico_vence' => now()->addMonths(8)->toDateString(),
                'alturas_certificado_vence' => now()->addMonths(10)->toDateString(), 'activo' => true,
            ]);
            $trab->empresa_id = $empresa->id;
            $trab->user_id = $user?->id;
            $trab->apto_alturas = true;
            $trab->save();
            $t[] = $trab;
        }
        // Un caso con certificado de alturas vencido, para ver el bloqueo.
        $t[6]->update(['alturas_certificado_vence' => now()->subDays(5)->toDateString()]);

        foreach ([
            ['moto', 'ABC12F', 'Honda', 'CB 125F', 2022, 125, 3],
            ['moto', 'XYZ34G', 'Yamaha', 'YBR 125', 2019, 125, 4],
            ['carro', 'JKL567', 'Toyota', 'Hilux', 2020, 2400, 5],
            ['motocarro', 'MNO89H', 'Bajaj', 'RE Cargo', 2021, 236, null],
        ] as [$tipo, $placa, $marca, $linea, $modelo, $cc, $conductor]) {
            Vehiculo::create([
                'empresa_id' => $empresa->id, 'tipo' => $tipo, 'placa' => $placa, 'marca' => $marca, 'linea' => $linea,
                'modelo' => $modelo, 'cilindraje' => $cc, 'kilometraje' => 15000,
                'soat_vence' => now()->addMonths(5)->toDateString(), 'tecnomecanica_vence' => now()->addDays(20)->toDateString(),
                'conductor_id' => $conductor !== null ? $t[$conductor]->id : null,
            ]);
        }

        // Fase 3: algunas filas de ejemplo en la matriz de peligros y el plan anual.
        foreach ([
            ['Instalación de redes', 'Tendido de fibra en postes', 'Condiciones de seguridad', 'Trabajo en alturas', 6, 3, 100, 6],
            ['Instalación de redes', 'Desplazamiento en moto', 'Condiciones de seguridad', 'Accidente de tránsito', 6, 4, 60, 4],
            ['Administrativo', 'Trabajo en computador', 'Biomecánico', 'Posturas prolongadas', 2, 4, 10, 3],
        ] as [$proceso, $actividad, $clase, $desc, $nd, $ne, $nc, $exp]) {
            (new \App\Models\Peligro(compact('proceso', 'actividad') + ['clasificacion' => $clase, 'descripcion' => $desc, 'nd' => $nd, 'ne' => $ne, 'nc' => $nc, 'expuestos' => $exp]))
                ->forceFill(['empresa_id' => $empresa->id])->save();
        }
        foreach ([['Inducción y reinducción en SST', 'H', '1.2.2', 2], ['Simulacro de evacuación', 'H', '5.1.1', 5],
            ['Autoevaluación de estándares mínimos', 'V', '2.4.1', 11], ['Revisión por la dirección', 'A', '6.1.4', 12]] as [$actividad, $ciclo, $estandar, $mes]) {
            (new \App\Models\Actividad(compact('actividad', 'ciclo', 'estandar', 'mes') + ['anio' => now()->year, 'estado' => $mes < now()->month ? 'ejecutada' : 'programada',
                'fecha_ejecucion' => $mes < now()->month ? now()->setMonth($mes)->toDateString() : null]))->forceFill(['empresa_id' => $empresa->id])->save();
        }
        // Fase 4: brigada, comités y un contratista de ejemplo.
        $crear = fn ($modelo, $datos) => (new $modelo($datos))->forceFill(['empresa_id' => $empresa->id])->save();
        $crear(\App\Models\Brigadista::class, ['trabajador_id' => $t[1]->id, 'funcion' => 'primeros_auxilios', 'curso_fecha' => now()->subMonths(10), 'curso_vence' => now()->addMonths(2)]);
        $crear(\App\Models\Brigadista::class, ['trabajador_id' => $t[3]->id, 'funcion' => 'contra_incendio', 'curso_fecha' => now()->subYears(2), 'curso_vence' => now()->subDays(10)]);
        foreach ([['copasst', 0, 'presidente', 'empleador'], ['copasst', 3, 'secretario', 'trabajadores'], ['convivencia', 1, 'presidente', 'trabajadores'], ['convivencia', 2, 'miembro', 'empleador']]
                 as [$comite, $i, $rol, $representa]) {
            $crear(\App\Models\ComiteMiembro::class, ['comite' => $comite, 'trabajador_id' => $t[$i]->id, 'rol' => $rol, 'representa' => $representa, 'principal' => true,
                'desde' => now()->subYear(), 'hasta' => now()->addYear()]);
        }
        $crear(\App\Models\Contratista::class, ['nombre' => 'Redes y Torres Ficticias S.A.S', 'nit' => '900000001', 'actividad' => 'Tendido de fibra óptica',
            'arl' => 'SURA', 'trabajadores' => 6, 'contrato_fin' => now()->addMonths(6), 'arl_vence' => now()->addDays(20), 'poliza_vence' => now()->addMonths(8), 'sgsst_puntaje' => 78.5]);
        // Vigilancia epidemiológica y batería psicosocial de ejemplo.
        $crear(\App\Models\CasoVigilancia::class, ['programa' => 'osteomuscular', 'trabajador_id' => $t[3]->id, 'clasificacion' => 'sintomatico', 'origen' => 'en_estudio',
            'diagnostico' => 'Dolor lumbar recurrente', 'ingreso' => now()->subMonths(3), 'proximo_control' => now()->addDays(15), 'estado' => 'activo']);
        $crear(\App\Models\CasoVigilancia::class, ['programa' => 'auditivo', 'trabajador_id' => $t[5]->id, 'clasificacion' => 'expuesto',
            'ingreso' => now()->subYear(), 'proximo_control' => now()->subDays(5), 'estado' => 'activo']);
        $psico = new \App\Models\AplicacionPsicosocial(['fecha' => now()->subMonths(8), 'entidad' => 'ARL SURA', 'profesional' => 'Psicóloga especialista (ficticia)',
            'poblacion' => 8, 'evaluados' => 7, 'intra_a' => 'medio', 'intra_b' => 'alto', 'extralaboral' => 'bajo', 'estres' => 'medio',
            'conclusiones' => 'Intervenir carga de trabajo y control sobre el trabajo en el personal operativo.']);
        $psico->calcularProxima();
        $psico->forceFill(['empresa_id' => $empresa->id])->save();
        // Fase 5: un accidente con incapacidad, ausentismo de enfermedad general y la auditoría del año, para ver los indicadores.
        $admin = User::where('email', 'admin@sst.test')->first();
        $hace = now()->subMonthNoOverflow()->startOfMonth()->addDays(9);
        $crear(\App\Models\Evento::class, ['tipo' => 'accidente', 'ocurrido_at' => $hace->copy()->setTime(10, 30), 'trabajador_id' => $t[4]->id, 'lugar' => 'Poste calle 10 (ficticio)',
            'descripcion' => 'Golpe en la mano con herramienta al empalmar fibra.', 'lesion' => 'Contusión', 'parte_cuerpo' => 'Mano', 'dias_incapacidad' => 4,
            'reportado_por' => $admin->id, 'estado' => 'reportado']);
        $crear(\App\Models\Incapacidad::class, ['trabajador_id' => $t[4]->id, 'origen' => 'accidente_trabajo', 'desde' => $hace, 'hasta' => $hace->copy()->addDays(3), 'dias' => 4, 'registrado_por' => $admin->id]);
        $crear(\App\Models\Incapacidad::class, ['trabajador_id' => $t[5]->id, 'origen' => 'enfermedad_general', 'desde' => now()->startOfMonth(), 'hasta' => now()->startOfMonth()->addDays(1), 'dias' => 2, 'registrado_por' => $admin->id]);
        $crear(\App\Models\Auditoria::class, ['anio' => now()->year, 'fecha' => now()->subMonths(2), 'auditor' => 'Auditor externo (ficticio)', 'competencia' => 'Especialista en SST con licencia vigente',
            'copasst' => true, 'alcance' => 'Estándares mínimos de la Res. 0312 y requisitos del Decreto 1072.', 'hallazgos' => 'Falta evidencia de la rendición de cuentas.',
            'conclusiones' => 'El sistema se mantiene; cerrar las acciones abiertas.']);
        $crear(\App\Models\ResponsableSst::class, ['trabajador_id' => $t[0]->id, 'formacion' => 'profesional', 'licencia' => 'LIC-0000-FICTICIA', 'licencia_vence' => now()->addYears(6),
            'curso_50h' => now()->subYears(2), 'actualizacion_vence' => now()->addDays(25), 'designado' => now()->subYears(2), 'estado' => 'activo']);
        $crear(\App\Models\Mantenimiento::class, ['anio' => now()->year, 'vehiculo_id' => Vehiculo::where('placa', 'JKL567')->value('id'), 'fecha' => now()->subMonth(), 'tipo' => 'preventivo',
            'kilometraje' => 14500, 'taller' => 'Taller ficticio', 'descripcion' => 'Cambio de aceite y filtros, revisión de frenos.', 'costo' => 280000,
            'proximo_km' => 19500, 'proxima_fecha' => now()->addMonths(5)]);
        session()->forget('empresa_id');
    }
}
