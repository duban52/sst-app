<?php

namespace App\Support;

use App\Models\Accion;
use App\Models\Actividad;
use App\Models\ComiteMiembro;
use App\Models\Empresa;
use App\Models\Evento;
use App\Models\Mantenimiento;
use App\Models\MetaPesv;
use App\Models\OperacionVial;
use App\Models\Registro;
use App\Models\RiesgoVial;
use App\Models\Trabajador;
use App\Models\Vehiculo;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Plan Estratégico de Seguridad Vial: Resolución 40595 de 2022 del Ministerio de Transporte
 * (metodología de 24 pasos, niveles por misionalidad y tamaño, 13 indicadores mínimos del paso 20).
 */
class Pesv
{
    /**
     * Constante K de la tasa de siniestros (indicador 1). El texto publicado de la resolución la imprime como "5000.000";
     * se usa 1.000.000 (siniestros por millón de km). ponytail: si la entidad verificadora pide otra, se cambia aquí.
     */
    public const K = 1000000;

    public const NIVELES = ['B' => 'Básico', 'E' => 'Estándar', 'A' => 'Avanzado'];

    public const ESTADOS = ['cumple' => 'Cumple', 'no_cumple' => 'No cumple', 'no_aplica' => 'No aplica', 'sin_verificar' => 'No verificado'];

    public const PERDIDAS = ['fatal' => 'Con fallecidos', 'grave' => 'Con heridos graves (más de 30 días de incapacidad)',
        'leve' => 'Con heridos leves (hasta 30 días)', 'simple' => 'Choque simple (solo daños materiales)'];

    public const AMBITOS = ['laboral' => 'Desplazamiento laboral (en misión)', 'in_itinere' => 'In itinere (casa-trabajo-casa)', 'no_laboral' => 'No laboral (vida personal)'];

    public const PROPIEDAD = ['propio' => 'Propio', 'arrendado' => 'Arrendado, leasing o renting', 'contratista' => 'De contratista', 'colaborador' => 'Del colaborador'];

    /** Paso => [nombre, fase, niveles en que aplica, qué pide la norma, dónde está la evidencia en la app [ruta, parámetros]]. */
    public const PASOS = [
        1 => ['Líder del diseño e implementación del PESV', 'Planificación', 'BEA', 'El nivel directivo designa un líder con poder de decisión; diligencia el reporte anual y los indicadores.', ['matrices.index', ['comites']]],
        2 => ['Comité de seguridad vial', 'Planificación', 'EA', 'Mínimo 3 personas con poder de decisión, incluido el líder; revisa el PESV al menos una vez por trimestre.', ['matrices.index', ['comites']]],
        3 => ['Política de seguridad vial', 'Planificación', 'BEA', 'Firmada por el representante legal, divulgada y revisada al menos cada 3 años.', ['documentos.index', []]],
        4 => ['Liderazgo, compromiso y corresponsabilidad del nivel directivo', 'Planificación', 'BEA', 'Recursos asignados y mínimo una reunión al año del nivel directivo con el comité de seguridad vial.', ['registros.index', ['actas']]],
        5 => ['Diagnóstico', 'Planificación', 'BEA', 'Anual: sedes, contratistas, colaboradores (licencia, infracciones, siniestros, capacitación), vehículos (SOAT, técnico-mecánica, mantenimiento) y rutas.', ['pesv.exportar', ['excel']]],
        6 => ['Caracterización, evaluación y control de riesgos', 'Planificación', 'BEA', 'Riesgos viales de desplazamientos laborales, in itinere y vías propias; nivel = exposición × probabilidad. Se actualiza cada año.', ['matrices.index', ['riesgos_viales']]],
        7 => ['Objetivos y metas del PESV', 'Planificación', 'BEA', 'Objetivos medibles y metas por trimestre, coherentes con la política.', ['matrices.index', ['metas_pesv']]],
        8 => ['Programas de gestión de riesgos críticos y factores de desempeño', 'Planificación', 'BEA', 'Gestión de la velocidad, fatiga, distracciones, alcohol y sustancias (pruebas aleatorias) y actores vulnerables.', ['matrices.index', ['pruebas_conductor']]],
        9 => ['Plan anual de trabajo', 'Implementación', 'BEA', 'Actividades, responsables, recursos y cronograma del año.', ['matrices.index', ['plan_pesv']]],
        10 => ['Competencia y plan anual de formación', 'Implementación', 'BEA', 'Perfil de los cargos que conducen y plan de formación en seguridad vial para todos los colaboradores.', ['registros.index', ['capacitaciones', 'categoria' => 'PESV (seguridad vial)']]],
        11 => ['Responsabilidad y comportamiento seguro', 'Implementación', 'A', 'Evaluación al menos anual del comportamiento de cada conductor: siniestros, infracciones, quejas y capacitaciones.', ['matrices.index', ['comparendos']]],
        12 => ['Plan de preparación y respuesta ante emergencias viales', 'Implementación', 'BEA', 'Cadena de llamadas, protocolo del primer respondiente y un simulacro de siniestro vial al año.', ['registros.index', ['simulacros']]],
        13 => ['Investigación interna de siniestros viales', 'Implementación', 'EA', 'Reportar todo siniestro; investigar los que tengan lesionados o fallecidos (factor humano, vía y vehículo) con plan de acción.', ['eventos.index', []]],
        14 => ['Vías seguras administradas por la organización', 'Implementación', 'BEA', 'Inspección al menos anual de vías internas, parqueaderos y rutas frecuentes.', ['registros.index', ['vias']]],
        15 => ['Planificación de desplazamientos laborales', 'Implementación', 'BEA', 'Rutas, horarios, pausas, jornada y condiciones antes de cada desplazamiento.', ['registros.index', ['desplazamientos']]],
        16 => ['Inspección de vehículos y equipos', 'Implementación', 'BEA', 'Inspección preoperacional diaria; los registros se guardan al menos 1 año.', ['registros.index', ['preop']]],
        17 => ['Mantenimiento y control de vehículos seguros', 'Implementación', 'BEA', 'Plan de mantenimiento preventivo y hoja de vida de cada vehículo.', ['matrices.index', ['mantenimientos']]],
        18 => ['Gestión del cambio y gestión de contratistas', 'Implementación', 'EA', 'Evaluar los cambios que afectan la seguridad vial y exigir a contratistas vehículos y conductores seguros.', ['matrices.index', ['contratistas']]],
        19 => ['Archivo y retención documental', 'Implementación', 'EA', 'Evidencias del PESV guardadas al menos 5 años (preoperacionales 1 año).', ['documentos.index', []]],
        20 => ['Indicadores y reporte de autogestión', 'Seguimiento', 'BEA', 'Los 13 indicadores con cortes trimestrales y el reporte anual a la entidad verificadora a más tardar el 31 de enero.', ['matrices.index', ['operacion_vial']]],
        21 => ['Registro y análisis estadístico de siniestros viales', 'Seguimiento', 'A', 'Siniestros clasificados por nivel de pérdida (pirámide de Hyden), separando lo laboral de lo no laboral, con tendencia y límite tolerable.', ['eventos.index', []]],
        22 => ['Auditoría anual', 'Seguimiento', 'BEA', 'Una auditoría interna al año, por alguien distinto al líder del PESV, planificada con el comité.', ['matrices.index', ['auditorias']]],
        23 => ['Mejora continua, acciones preventivas y correctivas', 'Mejora', 'BEA', 'Acciones desde indicadores, auditorías, investigaciones y visitas de verificación, con su cierre.', ['matrices.index', ['acciones']]],
        24 => ['Mecanismos de comunicación y participación', 'Mejora', 'BEA', 'Comunicar el PESV y recibir propuestas de los colaboradores al menos cada trimestre.', ['documentos.index', []]],
    ];

    /** Nivel según misionalidad (1 transporte, 2 otra actividad), flota y conductores; el más alto de los dos. Null = no obligada. */
    public static function nivel(int $misionalidad, int $flota, int $conductores): ?string
    {
        [$estandar, $avanzado] = $misionalidad === 1 ? [20, 50] : [50, 100];
        $grado = fn ($n, $minimo) => $n > $avanzado ? 3 : ($n >= $estandar ? 2 : ($n >= $minimo ? 1 : 0));
        $g = max($grado($flota, 11), $grado($conductores, 2));

        return [null, 'B', 'E', 'A'][$g];
    }

    public static function aplica(int $paso, ?string $nivel): bool
    {
        return str_contains(self::PASOS[$paso][2], $nivel ?? 'B');
    }

    /** Conductores: quien tiene vehículo asignado o hizo un preoperacional en el último año. */
    public static function conductores(): Collection
    {
        return Trabajador::where('activo', true)->where(fn ($q) => $q
            ->whereIn('id', Vehiculo::where('activo', true)->whereNotNull('conductor_id')->select('conductor_id'))
            ->orWhereIn('user_id', Registro::where('clave', 'like', 'preop_%')->where('created_at', '>=', now()->subYear())->select('user_id'))
        )->orderBy('nombre')->get();
    }

    /** Datos de la empresa activa para el tablero y el reporte. */
    public static function datos(Empresa $empresa): array
    {
        $flota = Vehiculo::where('activo', true)->count();
        $conductores = self::conductores();

        return [
            'flota' => $flota, 'conductores' => $conductores, 'nivel' => self::nivel((int) $empresa->pesv_misionalidad, $flota, $conductores->count()),
            'lider' => ComiteMiembro::where('comite', 'seguridad_vial')->where('rol', 'lider')
                ->where(fn ($q) => $q->whereNull('hasta')->orWhere('hasta', '>=', today()))->with('trabajador.user')->latest('desde')->first()?->trabajador,
            'comite' => ComiteMiembro::where('comite', 'seguridad_vial')->where(fn ($q) => $q->whereNull('hasta')->orWhere('hasta', '>=', today()))->count(),
        ];
    }

    /**
     * Los 13 indicadores mínimos (Res. 40595, paso 20, tabla 10) por trimestre y acumulado del año.
     * Cada fila: [número, nombre, niveles, fórmula, [T1..T4], año, unidad].
     */
    public static function indicadores(int $anio): array
    {
        $ini = Carbon::create($anio, 1, 1);
        $hasta = $anio < now()->year ? 4 : ($anio > now()->year ? 0 : now()->quarter);
        $tri = fn (Carbon $f) => $f->quarter;
        $pct = fn ($a, $b) => $b ? round(100 * $a / $b, 1) : null;
        // Mapea por trimestre (1-4) y el acumulado; los trimestres futuros quedan en blanco.
        $serie = function (callable $num, callable $den) use ($hasta, $pct) {
            $t = [];
            foreach (range(1, 4) as $q) {
                $t[$q] = $q <= $hasta ? $pct($num([$q]), $den([$q])) : null;
            }
            $todos = $hasta ? range(1, $hasta) : [];

            return [$t, $todos ? $pct($num($todos), $den($todos)) : null];
        };

        // Km recorridos por la flota: diferencia entre lecturas sucesivas del odómetro en los preoperacionales.
        $km = array_fill(1, 4, 0);
        Registro::where('clave', 'like', 'preop_%')->whereNotNull('vehiculo_id')
            ->whereBetween('created_at', [$ini->copy()->subYear(), $ini->copy()->endOfYear()])->orderBy('created_at')->get(['vehiculo_id', 'respuestas', 'created_at'])
            ->groupBy('vehiculo_id')->each(function ($lecturas) use (&$km, $anio) {
                $previo = null;
                foreach ($lecturas as $r) {
                    $valor = (int) ($r->respuestas['kilometraje'] ?? 0);
                    if ($previo !== null && $r->created_at->year === $anio) {
                        $km[$r->created_at->quarter] += max(0, $valor - $previo);
                    }
                    $previo = max($valor, $previo ?? 0);
                }
            });
        $kmDe = fn ($qs) => array_sum(array_intersect_key($km, array_flip($qs)));

        $siniestros = Evento::where('vial', true)->where('ambito', '!=', 'no_laboral')->whereYear('ocurrido_at', $anio)->get();
        $en = fn (Collection $c, $qs, $campo) => $c->filter(fn ($x) => in_array($tri($x->$campo), $qs, true));

        $filas = [];
        foreach (self::PERDIDAS as $k => $l) {
            [$t, $a] = $serie(fn ($qs) => $en($siniestros->where('perdida', $k), $qs, 'ocurrido_at')->count() * self::K / 100, $kmDe);
            $filas[] = ['1', "Tasa de siniestros viales: $l", 'BEA', 'Siniestros × 1.000.000 / km recorridos por la flota', $t, $a, 'por millón de km'];
        }
        $costo = fn ($qs) => $en($siniestros, $qs, 'ocurrido_at')->sum(fn ($e) => $e->costo_directo + $e->costo_indirecto);
        $filas[] = ['2', 'Costos de los siniestros viales (directos + indirectos)', 'EA', 'Suma de costos directos e indirectos', array_map(fn ($q) => $q <= $hasta ? $costo([$q]) : null, [1 => 1, 2 => 2, 3 => 3, 4 => 4]),
            $hasta ? $costo(range(1, $hasta)) : null, '$'];

        $riesgos = RiesgoVial::whereIn('anio', [$anio - 1, $anio])->get();
        $criticos = fn ($a) => $riesgos->where('anio', $a)->filter(fn ($r) => $r->nr() >= 6)->count();
        $filas[] = ['3.1', 'Riesgos viales identificados (RSVI): fin menos inicio del año', 'BEA', 'Riesgos del año − riesgos del año anterior', [], $riesgos->where('anio', $anio)->count() - $riesgos->where('anio', $anio - 1)->count(), 'riesgos'];
        $filas[] = ['3.2', 'Gestión de riesgos viales (GRV): riesgos críticos fin menos inicio', 'BEA', 'Críticos del año − críticos del año anterior', [], $criticos($anio) - $criticos($anio - 1), 'riesgos'];

        $metas = MetaPesv::where('anio', $anio)->get();
        $filas[] = ['4', 'Cumplimiento de metas del PESV', 'BEA', 'Metas alcanzadas / metas definidas × 100',
            ...$serie(fn ($qs) => $metas->whereIn('trimestre', $qs)->where('alcanzada', true)->count(), fn ($qs) => $metas->whereIn('trimestre', $qs)->count()), '%'];

        $plan = Actividad::where('sistema', 'pesv')->where('anio', $anio)->where('estado', '!=', 'cancelada')->get();
        $deTri = fn (Collection $c, $qs) => $c->filter(fn ($a) => in_array((int) ceil($a->mes / 3), $qs, true));
        $filas[] = ['5', 'Cumplimiento del plan anual de trabajo del PESV', 'BEA', 'Actividades ejecutadas / programadas × 100',
            ...$serie(fn ($qs) => $deTri($plan, $qs)->where('estado', 'ejecutada')->count(), fn ($qs) => $deTri($plan, $qs)->count()), '%'];

        $op = OperacionVial::where('anio', $anio)->get();
        $suma = fn ($campo) => fn ($qs) => $deTri($op, $qs)->sum($campo);
        $filas[] = ['6', 'Exceso de jornada laboral de conductores (%EJLC)', 'BEA', 'Excesos de jornada / días trabajados por los conductores × 100', ...$serie($suma('excesos_jornada'), $suma('dias_conductor')), '%'];
        $filas[] = ['7', 'Cobertura del programa de gestión de la velocidad (GVE)', 'EA', 'Vehículos en el programa / vehículos de desplazamientos laborales × 100', ...$serie($suma('vehiculos_velocidad'), $suma('vehiculos_laborales')), '%'];
        $filas[] = ['8', 'Excesos del límite de velocidad laboral (ELVL)', 'A', 'Desplazamientos con exceso de velocidad / desplazamientos × 100', ...$serie($suma('excesos_velocidad'), $suma('desplazamientos')), '%'];

        // Un preoperacional por vehículo y día cuenta como un vehículo inspeccionado.
        $preop = Registro::where('clave', 'like', 'preop_%')->whereYear('created_at', $anio)->get(['vehiculo_id', 'created_at'])
            ->unique(fn ($r) => $r->vehiculo_id.'|'.$r->created_at->toDateString());
        $filas[] = ['9', 'Inspecciones diarias preoperacionales (IDP)', 'BEA', 'Vehículos inspeccionados / vehículos que trabajaron (vehículo-día) × 100',
            ...$serie(fn ($qs) => $en($preop, $qs, 'created_at')->count(), $suma('dias_vehiculo')), '%'];

        // Programado = próximo mantenimiento que cae en el trimestre; ejecutado si después hubo un preventivo de ese vehículo.
        $mto = Mantenimiento::whereBetween('fecha', [$ini->copy()->subYear(), $ini->copy()->endOfYear()])->get();
        $programados = $mto->filter(fn ($m) => $m->proxima_fecha?->year === $anio);
        $hecho = fn ($m) => $mto->contains(fn ($x) => $x->vehiculo_id === $m->vehiculo_id && $x->tipo === 'preventivo' && $x->fecha->gt($m->fecha)
            && $x->fecha->lte($m->proxima_fecha->copy()->lastOfQuarter()));
        $filas[] = ['10', 'Cumplimiento del plan de mantenimiento preventivo (CPMVh)', 'BEA', 'Mantenimientos preventivos ejecutados / programados × 100',
            ...$serie(fn ($qs) => $en($programados, $qs, 'proxima_fecha')->filter($hecho)->count(), fn ($qs) => $en($programados, $qs, 'proxima_fecha')->count()), '%'];

        $formacion = $plan->where('formacion', true);
        $filas[] = ['11', 'Cumplimiento del plan de formación en seguridad vial', 'BEA', 'Capacitaciones ejecutadas / programadas × 100',
            ...$serie(fn ($qs) => $deTri($formacion, $qs)->where('estado', 'ejecutada')->count(), fn ($qs) => $deTri($formacion, $qs)->count()), '%'];

        // Cobertura acumulada: colaboradores distintos que asistieron a capacitaciones de seguridad vial en el año hasta el corte.
        $capac = Registro::where('clave', 'capacitacion')->whereYear('created_at', $anio)->whereNotIn('estado', ['rechazado'])->get(['respuestas', 'created_at'])
            ->filter(fn ($r) => $r->esFormacionVial());
        $total = Trabajador::where('activo', true)->count();
        $filas[] = ['12', 'Cobertura del plan de formación en seguridad vial', 'BEA', 'Colaboradores capacitados / total de colaboradores × 100',
            ...$serie(fn ($qs) => $capac->filter(fn ($r) => $r->created_at->quarter <= max($qs))->flatMap(fn ($r) => (array) ($r->respuestas['asistentes'] ?? []))->unique()->count(), fn () => $total), '%'];

        $nc = Accion::where('origen', 'auditoria_pesv')->whereYear('created_at', $anio)->get();
        $filas[] = ['13', 'No conformidades de auditoría cerradas (NCAC)', 'BEA', 'No conformidades cerradas / identificadas × 100', [], $pct($nc->where('estado', 'cerrada')->count(), $nc->count()), '%'];

        return array_map(fn ($f) => array_combine(['numero', 'nombre', 'niveles', 'formula', 'trimestres', 'anio', 'unidad'], $f), $filas);
    }
}
