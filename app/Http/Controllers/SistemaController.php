<?php

namespace App\Http\Controllers;

use App\Models\Accion;
use App\Models\Actividad;
use App\Models\AplicacionPsicosocial;
use App\Models\Auditoria;
use App\Models\Autoevaluacion;
use App\Models\Brigadista;
use App\Models\CasoVigilancia;
use App\Models\ComiteMiembro;
use App\Models\Contratista;
use App\Models\Documento;
use App\Models\Evento;
use App\Models\Mantenimiento;
use App\Models\Peligro;
use App\Models\Registro;
use App\Models\RequisitoLegal;
use App\Models\ResponsableSst;

/** Tablero del sistema de gestión: estado de cada componente con su indicador. */
class SistemaController extends Controller
{
    public function __invoke()
    {
        return view('sistema', ['tarjetas' => self::tarjetas()]);
    }

    /** [título, url, valor, nota] de cada componente; también son los insumos de la revisión por la dirección. */
    public static function tarjetas(): array
    {
        $eval = Autoevaluacion::orderByDesc('anio')->orderByDesc('id')->first();
        $plan = Actividad::where('sistema', 'sst')->where('anio', now()->year)->where('estado', '!=', 'cancelada')->where('mes', '<=', now()->month)->get();
        $caps = Registro::where('clave', 'capacitacion')->whereYear('created_at', now()->year)->with('firmas')->get();
        $programados = $caps->sum(fn ($r) => (int) $r->valor('programados'));
        $asistieron = $caps->sum(fn ($r) => $r->firmas->where('rol', 'Asistente')->whereNotNull('firmado_at')->count());
        $peligros = Peligro::all();
        $legal = RequisitoLegal::all();
        $acciones = Accion::where('estado', 'abierta')->get();

        $tarjetas = [
            ['Indicadores de la Res. 0312', route('indicadores.index'), 'Mes a mes', 'Frecuencia, severidad, mortalidad, enfermedad laboral y ausentismo'],
            ['Plan estratégico de seguridad vial (PESV)', route('pesv.index'), 'Res. 40595', '24 pasos, 13 indicadores y reporte de autogestión'],
            ['Estándares mínimos 0312', route('estandares.index'), $eval ? number_format($eval->puntaje, 1, ',', '.').'%' : 'Sin evaluar',
                $eval ? "{$eval->anio} · {$eval->valoracion()[0]}".($eval->estado === 'en_curso' ? ' (en curso)' : '') : 'Empieza la autoevaluación del año'],
            ['Plan anual de trabajo', route('matrices.index', 'plan'), $plan->count() ? round(100 * $plan->where('estado', 'ejecutada')->count() / $plan->count()).'%' : '—',
                'Cumplimiento a la fecha ('.$plan->where('estado', 'ejecutada')->count().' de '.$plan->count().')'],
            ['Capacitaciones', route('registros.index', 'capacitaciones'), $programados ? round(100 * $asistieron / $programados).'%' : '—',
                "Cobertura {$asistieron} de {$programados} programados · ".$caps->reject->esFormacionVial()->count().' de SST y '.$caps->filter->esFormacionVial()->count().' del PESV este año'],
            ['Documentos', route('documentos.index'), Documento::where('estado', 'vigente')->count(), Documento::where('estado', 'borrador')->count().' en revisión'],
            ['Matriz de peligros', route('matrices.index', 'peligros'), $peligros->count(),
                $peligros->filter(fn ($p) => in_array($p->nivel()[0], ['I', 'II']))->count().' riesgos no aceptables'],
            ['Matriz legal', route('matrices.index', 'legal'), $legal->count().' normas', $legal->whereNull('cumple')->count().' sin verificar'],
            ['Acciones y plan de mejoramiento', route('matrices.index', 'acciones'), $acciones->count().' abiertas',
                $acciones->filter(fn ($a) => $a->fecha_limite?->isPast())->count().' vencidas'],
        ];

        // Fase 4: salud, eventos, emergencias, comités y contratistas.
        $anio = Evento::whereYear('ocurrido_at', now()->year)->get();
        $tarjetas[] = ['Incidentes y accidentes', route('eventos.index'), $anio->whereIn('tipo', Evento::ACCIDENTES)->count().' accidentes',
            $anio->where('tipo', 'incidente')->count().' incidentes este año · '.Evento::where('estado', '!=', 'cerrado')->count().' casos abiertos'];
        $tarjetas[] = ['Brigada de emergencias', route('matrices.index', 'brigada'), Brigadista::count().' brigadistas',
            Registro::where('clave', 'simulacro')->whereYear('created_at', now()->year)->count().' simulacros este año'];
        $tarjetas[] = ['Simulacros', route('registros.index', 'simulacros'), Registro::where('clave', 'simulacro')->count(), 'registrados'];
        $tarjetas[] = ['Comités', route('matrices.index', 'comites'), ComiteMiembro::count().' miembros',
            Registro::where('clave', 'acta_comite')->whereYear('created_at', now()->year)->count().' actas este año'];
        $tarjetas[] = ['Actas de comités', route('registros.index', 'actas'), Registro::where('clave', 'acta_comite')->count(), 'registradas'];
        $contratistas = Contratista::where('estado', 'activo')->get();
        $tarjetas[] = ['Contratistas', route('matrices.index', 'contratistas'), $contratistas->count().' activos',
            $contratistas->filter(fn ($k) => ($v = $k->proximoVencimiento()) && $v[1]->isPast())->count().' con documentos vencidos'];

        $psico = AplicacionPsicosocial::latest('fecha')->first();
        $tarjetas[] = ['Riesgo psicosocial', route('matrices.index', 'psicosocial'), $psico ? 'Próxima '.$psico->proxima->format('d/m/Y') : 'Sin aplicar',
            $psico ? 'Última aplicación '.$psico->fecha->format('d/m/Y').' · cobertura '.$psico->cobertura().'%' : 'Batería de la Res. 2764 de 2022'];
        if (request()->user()->esRol('admin_sst')) {
            $casos = CasoVigilancia::where('estado', 'activo')->get();
            $tarjetas[] = ['Vigilancia epidemiológica', route('matrices.index', 'vigilancia'), $casos->count().' en seguimiento',
                $casos->filter(fn ($c) => $c->proximo_control?->isPast())->count().' controles vencidos'];
        }

        $auditoria = Auditoria::where('sistema', 'sst')->latest('fecha')->first();
        $tarjetas[] = ['Auditoría interna', route('matrices.index', ['auditorias', 'anio' => now()->year]), $auditoria ? $auditoria->fecha->format('d/m/Y') : 'Sin auditar',
            $auditoria?->anio == now()->year ? 'Auditoría del año hecha' : 'Falta la auditoría de '.now()->year];
        $revision = Registro::where('clave', 'revision_direccion')->latest()->first();
        $tarjetas[] = ['Revisión por la dirección', route('revision.index'), $revision ? $revision->created_at->format('d/m/Y') : 'Sin revisión',
            $revision?->created_at->year == now()->year ? 'Revisión del año hecha' : 'Falta la revisión de '.now()->year];

        $resp = ResponsableSst::where('estado', 'activo')->with('trabajador')->first();
        $tarjetas[] = ['Responsable del SG-SST', route('matrices.index', 'responsables'), $resp?->trabajador->nombre ?? 'Sin designar',
            $resp ? 'Licencia vigente hasta '.$resp->licencia_vence->format('d/m/Y') : 'Res. 0312: licencia y curso de 50 horas'];
        $tarjetas[] = ['Mantenimiento de vehículos', route('matrices.index', 'mantenimientos'), Mantenimiento::whereYear('fecha', now()->year)->count(), 'mantenimientos este año'];
        foreach ([['Gestión del cambio', 'cambios', 'gestion_cambio'], ['Análisis de vulnerabilidad', 'emergencias', 'vulnerabilidad'],
            ['Planes de rescate en alturas', 'rescate', 'plan_rescate'], ['Rendición de cuentas', 'rendicion', 'rendicion_cuentas'],
            ['Perfil sociodemográfico', 'sociodemografica', 'sociodemografica']] as [$titulo, $lista, $clave]) {
            $tarjetas[] = [$titulo, route('registros.index', $lista), Registro::where('clave', $clave)->count(), 'registros'];
        }
        $tarjetas[] = ['Bitácora', route('bitacora'), 'Auditoría de uso', 'Quién hizo qué y cuándo'];

        return $tarjetas;
    }
}
