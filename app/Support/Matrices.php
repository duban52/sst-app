<?php

namespace App\Support;

use App\Models\Accion;
use App\Models\Actividad;
use App\Models\Peligro;
use App\Models\RequisitoLegal;

/**
 * Definición de las matrices del SG-SST que se manejan como tablas editables: peligros (GTC 45), matriz legal,
 * plan anual de trabajo y acciones de mejora. Un solo controlador y dos vistas las sirven todas.
 * campos: nombre => [etiqueta, tipo (text|textarea|select|number|date|bool|trabajador), opciones, requerido]
 * columnas: etiqueta => fn ($fila) (listado, Excel y PDF); pdf: etiquetas que caben en el PDF (por defecto todas).
 */
class Matrices
{
    public const TIPOS = ['peligros', 'legal', 'plan', 'acciones', 'brigada', 'comites', 'contratistas', 'vigilancia', 'psicosocial', 'auditorias', 'responsables', 'mantenimientos'];

    private const SN = ['Si' => 'Sí', 'No' => 'No'];

    public static function def(string $tipo): array
    {
        abort_unless(in_array($tipo, self::TIPOS, true), 404);

        return self::$tipo();
    }

    private static function peligros(): array
    {
        $sino = fn ($b) => $b ? 'Sí' : 'No';

        return [
            'modelo' => Peligro::class, 'titulo' => 'Matriz de peligros y riesgos (GTC 45)', 'singular' => 'peligro', 'codigo' => 'FT-SST-IPEVR',
            'ayuda' => 'NP = ND × NE; NR = NP × NC. Niveles I y II no son aceptables: requieren intervención. Ordenada de mayor a menor riesgo.',
            'campos' => [
                'proceso' => ['Proceso', 'text', null, true], 'zona' => ['Zona o lugar', 'text'],
                'actividad' => ['Actividad', 'text', null, true], 'tarea' => ['Tarea', 'text'],
                'rutinaria' => ['Rutinaria', 'bool'],
                'clasificacion' => ['Clasificación del peligro', 'select', array_combine(Gtc45::CLASIFICACION, Gtc45::CLASIFICACION), true],
                'descripcion' => ['Descripción del peligro', 'text', null, true], 'efectos' => ['Efectos posibles', 'textarea'],
                'ctrl_fuente' => ['Controles existentes en la fuente', 'textarea'], 'ctrl_medio' => ['Controles existentes en el medio', 'textarea'],
                'ctrl_individuo' => ['Controles existentes en el individuo', 'textarea'],
                'nd' => ['Nivel de deficiencia (ND)', 'select', Gtc45::ND, true], 'ne' => ['Nivel de exposición (NE)', 'select', Gtc45::NE, true],
                'nc' => ['Nivel de consecuencia (NC)', 'select', Gtc45::NC, true], 'expuestos' => ['Número de expuestos', 'number', null, true],
                'peor_consecuencia' => ['Peor consecuencia', 'text'], 'requisito_legal' => ['Existe requisito legal específico', 'bool'],
                'med_eliminacion' => ['Medida: eliminación', 'textarea'], 'med_sustitucion' => ['Medida: sustitución', 'textarea'],
                'med_ingenieria' => ['Medida: controles de ingeniería', 'textarea'],
                'med_administrativos' => ['Medida: controles administrativos, señalización, advertencia', 'textarea'],
                'med_epp' => ['Medida: equipos y elementos de protección personal', 'textarea'],
            ],
            'columnas' => [
                'Peligro' => fn ($p) => $p->descripcion, 'Proceso' => fn ($p) => $p->proceso, 'Zona' => fn ($p) => $p->zona,
                'Actividad' => fn ($p) => $p->actividad, 'Tarea' => fn ($p) => $p->tarea, 'Rutinaria' => fn ($p) => $sino($p->rutinaria),
                'Clasificación' => fn ($p) => $p->clasificacion, 'Efectos' => fn ($p) => $p->efectos,
                'Control fuente' => fn ($p) => $p->ctrl_fuente, 'Control medio' => fn ($p) => $p->ctrl_medio, 'Control individuo' => fn ($p) => $p->ctrl_individuo,
                'ND' => fn ($p) => $p->nd, 'NE' => fn ($p) => $p->ne, 'NP' => fn ($p) => $p->np(), 'Interpretación NP' => fn ($p) => Gtc45::interpretacionNp($p->np()),
                'NC' => fn ($p) => $p->nc, 'NR' => fn ($p) => $p->nr(), 'Nivel de riesgo' => fn ($p) => $p->nivel()[0], 'Aceptabilidad' => fn ($p) => $p->nivel()[1],
                'Expuestos' => fn ($p) => $p->expuestos, 'Peor consecuencia' => fn ($p) => $p->peor_consecuencia, 'Requisito legal' => fn ($p) => $sino($p->requisito_legal),
                'Eliminación' => fn ($p) => $p->med_eliminacion, 'Sustitución' => fn ($p) => $p->med_sustitucion, 'Ingeniería' => fn ($p) => $p->med_ingenieria,
                'Administrativos' => fn ($p) => $p->med_administrativos, 'EPP' => fn ($p) => $p->med_epp,
            ],
            'pdf' => ['Peligro', 'Proceso', 'Actividad', 'Clasificación', 'NP', 'NC', 'NR', 'Nivel de riesgo', 'Aceptabilidad', 'Expuestos'],
            'tarjeta' => fn ($p) => [$p->descripcion, "{$p->proceso} · {$p->actividad} · {$p->clasificacion}",
                'Nivel '.$p->nivel()[0].' · NR '.$p->nr(), ['I' => 'red', 'II' => 'amber', 'III' => 'yellow', 'IV' => 'green'][$p->nivel()[0]]],
            // ponytail: el orden por NR se hace en memoria; una matriz de peligros rara vez pasa de unos cientos de filas.
            'consulta' => fn ($q) => $q->get()->sortByDesc(fn ($p) => $p->nr())->values(),
            'resumen' => fn ($filas) => collect(['I', 'II', 'III', 'IV'])->map(fn ($n) => ["Nivel $n", $filas->filter(fn ($p) => $p->nivel()[0] === $n)->count(),
                Gtc45::nivelRiesgo(['I' => 600, 'II' => 150, 'III' => 40, 'IV' => 20][$n])[1]])->all(),
        ];
    }

    private static function legal(): array
    {
        $cumple = ['Si' => 'Cumple', 'Parcial' => 'Cumple parcialmente', 'No' => 'No cumple', 'NA' => 'No aplica'];

        return [
            'modelo' => RequisitoLegal::class, 'titulo' => 'Matriz legal', 'singular' => 'requisito', 'codigo' => 'FT-SST-ML',
            'ayuda' => 'Viene con las normas de SST que aplican a casi toda empresa; ajústala a la actividad económica y verifica el cumplimiento al menos una vez al año.',
            'campos' => [
                'tipo' => ['Tipo de norma', 'select', array_combine($t = ['Ley', 'Decreto Ley', 'Decreto', 'Resolución', 'Circular', 'Norma técnica', 'Otro'], $t), true],
                'numero' => ['Número', 'text', null, true], 'anio' => ['Año', 'number', null, true], 'emisor' => ['Emisor', 'text', null, true],
                'titulo' => ['Título o epígrafe', 'text', null, true], 'tema' => ['Tema', 'text', null, true], 'articulos' => ['Artículos que aplican', 'text'],
                'obligacion' => ['Obligación para la empresa', 'textarea', null, true], 'cumple' => ['Cumplimiento', 'select', $cumple],
                'evidencia' => ['Evidencia del cumplimiento', 'textarea'], 'responsable' => ['Responsable', 'text'],
                'fecha_verificacion' => ['Fecha de verificación', 'date'],
            ],
            'columnas' => [
                'Norma' => fn ($r) => "{$r->tipo} {$r->numero} de {$r->anio}", 'Emisor' => fn ($r) => $r->emisor, 'Título' => fn ($r) => $r->titulo,
                'Tema' => fn ($r) => $r->tema, 'Artículos' => fn ($r) => $r->articulos, 'Obligación' => fn ($r) => $r->obligacion,
                'Cumplimiento' => fn ($r) => $cumple[$r->cumple] ?? 'Sin verificar', 'Evidencia' => fn ($r) => $r->evidencia,
                'Responsable' => fn ($r) => $r->responsable, 'Verificado' => fn ($r) => $r->fecha_verificacion,
            ],
            'pdf' => ['Norma', 'Tema', 'Artículos', 'Obligación', 'Cumplimiento', 'Evidencia', 'Verificado'],
            'tarjeta' => fn ($r) => ["{$r->tipo} {$r->numero} de {$r->anio}", $r->titulo, $cumple[$r->cumple] ?? 'Sin verificar',
                ['Si' => 'green', 'Parcial' => 'amber', 'No' => 'red', 'NA' => 'gray'][$r->cumple] ?? 'gray'],
            'consulta' => fn ($q) => $q->orderBy('anio')->orderBy('tipo')->get(),
            'resumen' => fn ($f) => [
                ['Normas', $f->count(), ''],
                ['Cumplimiento', ($ap = $f->whereNotIn('cumple', ['NA'])->count()) ? round(100 * $f->where('cumple', 'Si')->count() / $ap).'%' : '—', 'de las que aplican'],
                ['Sin verificar', $f->whereNull('cumple')->count(), ''],
            ],
        ];
    }

    private static function plan(): array
    {
        $meses = array_combine(range(1, 12), ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']);

        return [
            'modelo' => Actividad::class, 'titulo' => 'Plan anual de trabajo', 'singular' => 'actividad', 'codigo' => 'FT-SST-PAT', 'por_anio' => true,
            'ayuda' => 'Firmado por el empleador y el responsable del SG-SST (Res. 0312, ítem 2.4.1). Cumplimiento = ejecutadas / programadas hasta el mes actual.',
            'campos' => [
                'anio' => ['Año', 'number', null, true], 'actividad' => ['Actividad', 'text', null, true],
                'ciclo' => ['Ciclo PHVA', 'select', Estandares0312::CICLOS, true],
                'estandar' => ['Ítem de la Res. 0312 que cubre', 'select', collect(Estandares0312::ITEMS)->map(fn ($i, $c) => $c.' '.$i[2])->all()],
                'responsable_id' => ['Responsable', 'trabajador'], 'mes' => ['Mes programado', 'select', $meses, true],
                'recursos' => ['Recursos', 'text'], 'estado' => ['Estado', 'select', \App\Models\Actividad::ESTADOS, true],
                'fecha_ejecucion' => ['Fecha de ejecución', 'date'], 'evidencia' => ['Evidencia', 'textarea'],
            ],
            'columnas' => [
                'Actividad' => fn ($a) => $a->actividad, 'Ciclo' => fn ($a) => Estandares0312::CICLOS[$a->ciclo] ?? $a->ciclo,
                'Estándar' => fn ($a) => $a->estandar, 'Responsable' => fn ($a) => $a->responsable?->nombre, 'Mes' => fn ($a) => $meses[$a->mes],
                'Recursos' => fn ($a) => $a->recursos, 'Estado' => fn ($a) => Actividad::ESTADOS[$a->estado],
                'Ejecutada el' => fn ($a) => $a->fecha_ejecucion, 'Evidencia' => fn ($a) => $a->evidencia,
            ],
            'tarjeta' => fn ($a) => [$a->actividad, $meses[$a->mes].' · '.(Estandares0312::CICLOS[$a->ciclo] ?? '').($a->responsable ? ' · '.$a->responsable->nombre : ''),
                Actividad::ESTADOS[$a->estado], ['programada' => ($a->anio < now()->year || ($a->anio == now()->year && $a->mes < now()->month)) ? 'red' : 'gray', 'ejecutada' => 'green', 'cancelada' => 'gray'][$a->estado]],
            'consulta' => fn ($q) => $q->with('responsable')->orderBy('mes')->orderBy('id')->get(),
            'resumen' => function ($f) {
                $anio = $f->first()?->anio ?? now()->year;
                $vencidas = $f->where('estado', '!=', 'cancelada')->filter(fn ($a) => $anio < now()->year || $a->mes <= now()->month);

                return [
                    ['Actividades', $f->where('estado', '!=', 'cancelada')->count(), $f->where('estado', 'cancelada')->count().' canceladas'],
                    ['Ejecutadas', $f->where('estado', 'ejecutada')->count(), ''],
                    ['Cumplimiento', $vencidas->count() ? round(100 * $vencidas->where('estado', 'ejecutada')->count() / $vencidas->count()).'%' : '—', 'a la fecha'],
                ];
            },
        ];
    }

    private static function acciones(): array
    {
        $estados = ['abierta' => 'Abierta', 'cerrada' => 'Cerrada'];

        return [
            'modelo' => Accion::class, 'titulo' => 'Plan de mejoramiento y acciones', 'singular' => 'acción', 'codigo' => 'FT-SST-ACPM',
            'ayuda' => 'Acciones correctivas, preventivas y de mejora de cualquier origen. Las de la autoevaluación 0312 se crean solas al cerrarla.',
            'campos' => [
                'origen' => ['Origen', 'select', Accion::ORIGENES, true], 'origen_detalle' => ['Detalle del origen', 'text'],
                'tipo' => ['Tipo', 'select', Accion::TIPOS, true], 'descripcion' => ['Acción a ejecutar', 'textarea', null, true],
                'responsable_id' => ['Responsable', 'trabajador'], 'fecha_limite' => ['Fecha límite', 'date'],
                'estado' => ['Estado', 'select', $estados, true], 'cierre' => ['Cierre: qué se hizo y su eficacia', 'textarea'],
            ],
            'columnas' => [
                'Acción' => fn ($a) => $a->descripcion, 'Origen' => fn ($a) => Accion::ORIGENES[$a->origen], 'Detalle' => fn ($a) => $a->origen_detalle,
                'Tipo' => fn ($a) => Accion::TIPOS[$a->tipo], 'Responsable' => fn ($a) => $a->responsable?->nombre, 'Fecha límite' => fn ($a) => $a->fecha_limite,
                'Estado' => fn ($a) => $estados[$a->estado], 'Cierre' => fn ($a) => $a->cierre, 'Cerrada el' => fn ($a) => $a->cerrada_at,
            ],
            'tarjeta' => fn ($a) => [$a->descripcion, Accion::ORIGENES[$a->origen].($a->origen_detalle ? " · {$a->origen_detalle}" : '').($a->responsable ? ' · '.$a->responsable->nombre : ''),
                $a->estado === 'cerrada' ? 'Cerrada' : ($a->fecha_limite ? 'Vence '.$a->fecha_limite->format('d/m/Y') : 'Abierta'),
                $a->estado === 'cerrada' ? 'green' : ($a->fecha_limite?->isPast() ? 'red' : 'amber')],
            'consulta' => fn ($q) => $q->with('responsable')->orderByRaw("estado = 'cerrada'")->orderByRaw('fecha_limite is null')->orderBy('fecha_limite')->get(),
            'resumen' => fn ($f) => [
                ['Abiertas', $f->where('estado', 'abierta')->count(), ''],
                ['Vencidas', $f->where('estado', 'abierta')->filter(fn ($a) => $a->fecha_limite?->isPast())->count(), ''],
                ['Cerradas', $f->where('estado', 'cerrada')->count(), ''],
            ],
        ];
    }
    private static function brigada(): array
    {
        $f = \App\Models\Brigadista::FUNCIONES;

        return [
            'modelo' => \App\Models\Brigadista::class, 'titulo' => 'Brigada de emergencias', 'singular' => 'brigadista', 'codigo' => 'FT-SST-BRI',
            'ayuda' => 'Integrantes de la brigada y vigencia de su entrenamiento (Decreto 1072, 2.2.4.6.25). Los simulacros se registran en Simulacros.',
            'campos' => [
                'trabajador_id' => ['Trabajador', 'trabajador', null, true], 'funcion' => ['Función', 'select', $f, true], 'sede' => ['Sede o turno', 'text'],
                'curso_fecha' => ['Último entrenamiento', 'date'], 'curso_vence' => ['Entrenamiento vence', 'date'],
            ],
            'columnas' => [
                'Brigadista' => fn ($b) => $b->trabajador->nombre, 'Cargo' => fn ($b) => $b->trabajador->cargo, 'Teléfono' => fn ($b) => $b->trabajador->telefono,
                'Función' => fn ($b) => $f[$b->funcion], 'Sede' => fn ($b) => $b->sede, 'Entrenamiento' => fn ($b) => $b->curso_fecha, 'Vence' => fn ($b) => $b->curso_vence,
            ],
            'tarjeta' => fn ($b) => [$b->trabajador->nombre, $f[$b->funcion].($b->sede ? " · {$b->sede}" : ''),
                $b->curso_vence ? 'Vence '.$b->curso_vence->format('d/m/Y') : 'Sin entrenamiento', self::color($b->curso_vence)],
            'consulta' => fn ($q) => $q->with('trabajador')->orderBy('funcion')->get(),
            'resumen' => fn ($x) => [['Brigadistas', $x->count(), ''], ['Entrenamiento vencido', $x->filter(fn ($b) => ! $b->curso_vence || $b->curso_vence->isPast())->count(), 'o sin registrar']],
        ];
    }

    private static function comites(): array
    {
        $c = \App\Models\ComiteMiembro::COMITES;
        $r = \App\Models\ComiteMiembro::ROLES;
        $rep = ['empleador' => 'Del empleador', 'trabajadores' => 'De los trabajadores'];

        return [
            'modelo' => \App\Models\ComiteMiembro::class, 'titulo' => 'Comités: COPASST, vigía y convivencia', 'singular' => 'miembro', 'codigo' => 'FT-SST-COM',
            'ayuda' => 'Periodo de 2 años. COPASST (Res. 2013 de 1986) o vigía si hay menos de 10 trabajadores; comité de convivencia (Res. 3461 de 2025: paritario, 2 años, reunión mensual). Las actas se registran en Actas de comités.',
            'campos' => [
                'comite' => ['Comité', 'select', $c, true], 'trabajador_id' => ['Trabajador', 'trabajador', null, true], 'rol' => ['Rol', 'select', $r, true],
                'representa' => ['Representa a', 'select', $rep, true], 'principal' => ['Es principal (si no, suplente)', 'bool'],
                'desde' => ['Desde', 'date', null, true], 'hasta' => ['Hasta', 'date'],
            ],
            'columnas' => [
                'Comité' => fn ($m) => $c[$m->comite], 'Nombre' => fn ($m) => $m->trabajador->nombre, 'Cargo' => fn ($m) => $m->trabajador->cargo, 'Rol' => fn ($m) => $r[$m->rol],
                'Representa' => fn ($m) => $rep[$m->representa], 'Principal' => fn ($m) => $m->principal ? 'Principal' : 'Suplente', 'Desde' => fn ($m) => $m->desde, 'Hasta' => fn ($m) => $m->hasta,
            ],
            'tarjeta' => fn ($m) => [$m->trabajador->nombre, $c[$m->comite].' · '.$r[$m->rol].' · '.$rep[$m->representa].($m->principal ? '' : ' · suplente'),
                $m->hasta ? 'Hasta '.$m->hasta->format('d/m/Y') : 'Vigente', self::color($m->hasta)],
            'consulta' => fn ($q) => $q->with('trabajador')->orderBy('comite')->orderBy('rol')->get(),
            'resumen' => fn ($x) => collect($c)->map(fn ($l, $k) => [$l, $x->where('comite', $k)->count(), 'miembros'])->values()->all(),
        ];
    }

    private static function contratistas(): array
    {
        return [
            'modelo' => \App\Models\Contratista::class, 'titulo' => 'Contratistas', 'singular' => 'contratista', 'codigo' => 'FT-SST-CON',
            'ayuda' => 'Verificar antes del ingreso la afiliación a la ARL de su personal y su SG-SST (Decreto 1072, 2.2.4.6.28).',
            'campos' => [
                'nombre' => ['Razón social', 'text', null, true], 'nit' => ['NIT', 'text', null, true], 'actividad' => ['Actividad u objeto del contrato', 'text', null, true],
                'contacto' => ['Contacto', 'text'], 'telefono' => ['Teléfono', 'text'], 'arl' => ['ARL', 'text'], 'trabajadores' => ['Trabajadores en la empresa', 'number'],
                'contrato_fin' => ['Fin del contrato', 'date'], 'arl_vence' => ['Afiliación ARL vigente hasta', 'date'], 'poliza_vence' => ['Póliza vigente hasta', 'date'],
                'sgsst_puntaje' => ['Puntaje de su autoevaluación 0312 (%)', 'number'], 'estado' => ['Estado', 'select', ['activo' => 'Activo', 'inactivo' => 'Inactivo'], true],
                'observaciones' => ['Observaciones', 'textarea'],
            ],
            'columnas' => [
                'Contratista' => fn ($k) => $k->nombre, 'NIT' => fn ($k) => $k->nit, 'Actividad' => fn ($k) => $k->actividad, 'Contacto' => fn ($k) => $k->contacto,
                'Teléfono' => fn ($k) => $k->telefono, 'ARL' => fn ($k) => $k->arl, 'Trabajadores' => fn ($k) => $k->trabajadores, 'Contrato hasta' => fn ($k) => $k->contrato_fin,
                'ARL hasta' => fn ($k) => $k->arl_vence, 'Póliza hasta' => fn ($k) => $k->poliza_vence, 'SG-SST (%)' => fn ($k) => $k->sgsst_puntaje, 'Estado' => fn ($k) => ucfirst($k->estado),
            ],
            'pdf' => ['Contratista', 'NIT', 'Actividad', 'ARL', 'Contrato hasta', 'ARL hasta', 'Póliza hasta', 'SG-SST (%)'],
            'tarjeta' => function ($k) {
                $v = $k->proximoVencimiento();

                return [$k->nombre, "NIT {$k->nit} · {$k->actividad}", $k->estado === 'inactivo' ? 'Inactivo' : ($v ? "{$v[0]} vence ".$v[1]->format('d/m/Y') : 'Sin fechas'),
                    $k->estado === 'inactivo' ? 'gray' : self::color($v[1] ?? null)];
            },
            'consulta' => fn ($q) => $q->orderBy('estado')->orderBy('nombre')->get(),
            'resumen' => fn ($x) => [['Activos', $x->where('estado', 'activo')->count(), ''],
                ['Con documentos vencidos', $x->where('estado', 'activo')->filter(fn ($k) => ($v = $k->proximoVencimiento()) && $v[1]->isPast())->count(), '']],
        ];
    }

    private static function vigilancia(): array
    {
        $p = \App\Models\CasoVigilancia::PROGRAMAS;
        $c = \App\Models\CasoVigilancia::CLASIFICACION;
        $o = ['comun' => 'Común', 'laboral' => 'Laboral', 'en_estudio' => 'En estudio'];
        $e = ['activo' => 'En seguimiento', 'egresado' => 'Egresado del programa'];

        return [
            'modelo' => \App\Models\CasoVigilancia::class, 'titulo' => 'Vigilancia epidemiológica', 'singular' => 'caso', 'codigo' => 'FT-SST-PVE', 'privado' => true,
            'ayuda' => 'Trabajadores en cada programa de vigilancia según los peligros prioritarios y los diagnósticos de salud (Decreto 1072, 2.2.4.6.24). Diagnóstico, recomendaciones y seguimiento se guardan cifrados y solo los ve SST.',
            'campos' => [
                'programa' => ['Programa', 'select', $p, true], 'trabajador_id' => ['Trabajador', 'trabajador', null, true],
                'clasificacion' => ['Clasificación', 'select', $c, true], 'origen' => ['Origen', 'select', $o],
                'diagnostico' => ['Diagnóstico o hallazgo', 'textarea'], 'recomendaciones' => ['Recomendaciones médicas', 'textarea'],
                'seguimiento' => ['Seguimiento (fechas, controles, evolución)', 'textarea'],
                'ingreso' => ['Ingreso al programa', 'date', null, true], 'proximo_control' => ['Próximo control', 'date'],
                'estado' => ['Estado', 'select', $e, true],
            ],
            'columnas' => [
                'Trabajador' => fn ($x) => $x->trabajador->nombre, 'Cédula' => fn ($x) => $x->trabajador->cedula, 'Cargo' => fn ($x) => $x->trabajador->cargo,
                'Programa' => fn ($x) => $p[$x->programa], 'Clasificación' => fn ($x) => $c[$x->clasificacion], 'Origen' => fn ($x) => $o[$x->origen] ?? '',
                'Diagnóstico' => fn ($x) => $x->diagnostico, 'Recomendaciones' => fn ($x) => $x->recomendaciones, 'Seguimiento' => fn ($x) => $x->seguimiento,
                'Ingreso' => fn ($x) => $x->ingreso, 'Próximo control' => fn ($x) => $x->proximo_control, 'Estado' => fn ($x) => $e[$x->estado],
            ],
            'pdf' => ['Trabajador', 'Programa', 'Clasificación', 'Origen', 'Recomendaciones', 'Ingreso', 'Próximo control', 'Estado'],
            'tarjeta' => fn ($x) => [$x->trabajador->nombre, $p[$x->programa].' · '.$c[$x->clasificacion],
                $x->estado === 'egresado' ? 'Egresado' : ($x->proximo_control ? 'Control '.$x->proximo_control->format('d/m/Y') : 'Sin control programado'),
                $x->estado === 'egresado' ? 'gray' : ($x->proximo_control ? self::color($x->proximo_control) : 'amber')],
            'consulta' => fn ($q) => $q->with('trabajador')->orderBy('estado')->orderBy('programa')->get(),
            'resumen' => fn ($x) => [
                ['En seguimiento', $x->where('estado', 'activo')->count(), ''],
                ['Casos confirmados', $x->where('estado', 'activo')->where('clasificacion', 'confirmado')->count(), ''],
                ['Controles vencidos', $x->where('estado', 'activo')->filter(fn ($k) => $k->proximo_control?->isPast())->count(), ''],
            ],
        ];
    }

    private static function psicosocial(): array
    {
        $n = \App\Models\AplicacionPsicosocial::NIVELES;
        $nivel = fn ($v) => $n[$v] ?? '—';

        return [
            'modelo' => \App\Models\AplicacionPsicosocial::class, 'titulo' => 'Batería de riesgo psicosocial', 'singular' => 'aplicación', 'codigo' => 'FT-SST-PSI',
            'ayuda' => 'Res. 2764 de 2022. La aplica un psicólogo especialista o la IPS; aquí solo va el informe consolidado por grupos (la empresa no puede guardar los cuestionarios ni resultados individuales). Se repite cada año si la forma A o B da riesgo alto o muy alto, y cada 2 años si no; la próxima fecha se calcula sola desde la aplicación (la norma la cuenta desde el inicio de la intervención).',
            'campos' => [
                'fecha' => ['Fecha de aplicación', 'date', null, true], 'entidad' => ['IPS, ARL o proveedor', 'text', null, true],
                'profesional' => ['Psicólogo responsable', 'text', null, true], 'licencia' => ['Licencia en SST del psicólogo', 'text'],
                'poblacion' => ['Trabajadores de la empresa', 'number', null, true], 'evaluados' => ['Trabajadores evaluados', 'number', null, true],
                'intra_a' => ['Nivel intralaboral forma A (jefes, profesionales, técnicos)', 'select', $n], 'intra_b' => ['Nivel intralaboral forma B (auxiliares y operativos)', 'select', $n],
                'extralaboral' => ['Nivel extralaboral', 'select', $n], 'estres' => ['Nivel de estrés', 'select', $n],
                'conclusiones' => ['Conclusiones y recomendaciones de intervención', 'textarea'], 'informe_path' => ['Informe consolidado (PDF)', 'archivo'],
            ],
            'antes_guardar' => fn ($a) => $a->calcularProxima(),
            'columnas' => [
                'Fecha' => fn ($a) => $a->fecha, 'Entidad' => fn ($a) => $a->entidad, 'Psicólogo' => fn ($a) => $a->profesional, 'Licencia' => fn ($a) => $a->licencia,
                'Evaluados' => fn ($a) => "{$a->evaluados} de {$a->poblacion}", 'Cobertura (%)' => fn ($a) => $a->cobertura(),
                'Intralaboral A' => fn ($a) => $nivel($a->intra_a), 'Intralaboral B' => fn ($a) => $nivel($a->intra_b),
                'Extralaboral' => fn ($a) => $nivel($a->extralaboral), 'Estrés' => fn ($a) => $nivel($a->estres),
                'Conclusiones' => fn ($a) => $a->conclusiones, 'Próxima aplicación' => fn ($a) => $a->proxima,
            ],
            'pdf' => ['Fecha', 'Entidad', 'Evaluados', 'Intralaboral A', 'Intralaboral B', 'Extralaboral', 'Estrés', 'Próxima aplicación'],
            'tarjeta' => fn ($a) => ['Aplicación del '.$a->fecha->format('d/m/Y'), "{$a->entidad} · {$a->evaluados} de {$a->poblacion} evaluados · intralaboral A: ".$nivel($a->intra_a).', B: '.$nivel($a->intra_b),
                'Próxima '.$a->proxima?->format('d/m/Y'), self::color($a->proxima)],
            'consulta' => fn ($q) => $q->orderByDesc('fecha')->get(),
            'resumen' => fn ($x) => [
                ['Última aplicación', $x->first()?->fecha->format('d/m/Y') ?? 'Ninguna', $x->first() ? 'cobertura '.$x->first()->cobertura().'%' : 'Res. 2764 de 2022'],
                ['Próxima aplicación', $x->first()?->proxima?->format('d/m/Y') ?? '—', $x->first()?->proxima?->isPast() ? 'vencida' : ''],
            ],
        ];
    }

    private static function auditorias(): array
    {
        $detalle = fn ($a) => 'Auditoría del '.$a->fecha->format('d/m/Y');

        return [
            'modelo' => \App\Models\Auditoria::class, 'titulo' => 'Auditoría interna del SG-SST', 'singular' => 'auditoría', 'codigo' => 'FT-SST-AUD', 'por_anio' => true,
            'ayuda' => 'Una vez al año como mínimo, planificada con el COPASST o el vigía y hecha por alguien competente e independiente de lo auditado (Decreto 1072, 2.2.4.6.29 y 2.2.4.6.30). Cada hallazgo se registra como acción desde la auditoría.',
            'campos' => [
                'anio' => ['Año', 'number', null, true], 'fecha' => ['Fecha', 'date', null, true], 'auditor' => ['Auditor', 'text', null, true],
                'competencia' => ['Formación o licencia del auditor', 'text'], 'copasst' => ['Se planificó con el COPASST o vigía', 'bool'],
                'alcance' => ['Alcance y criterios auditados', 'textarea', null, true], 'hallazgos' => ['Hallazgos (no conformidades y observaciones)', 'textarea'],
                'conclusiones' => ['Conclusiones', 'textarea'], 'informe_path' => ['Informe de auditoría (PDF)', 'archivo'],
            ],
            'columnas' => [
                'Fecha' => fn ($a) => $a->fecha, 'Auditor' => fn ($a) => $a->auditor, 'Competencia' => fn ($a) => $a->competencia,
                'Con COPASST' => fn ($a) => $a->copasst ? 'Sí' : 'No', 'Alcance' => fn ($a) => $a->alcance, 'Hallazgos' => fn ($a) => $a->hallazgos,
                'Conclusiones' => fn ($a) => $a->conclusiones,
                'Acciones abiertas' => fn ($a) => Accion::where('origen', 'auditoria')->where('origen_detalle', $detalle($a))->where('estado', 'abierta')->count(),
            ],
            'tarjeta' => fn ($a) => [$detalle($a), "{$a->auditor} · ".($a->copasst ? 'planificada con el COPASST' : 'sin participación del COPASST'),
                $a->informe_path ? 'Con informe' : 'Sin informe', $a->informe_path && $a->copasst ? 'green' : 'amber'],
            'enlace' => fn ($a) => ['+ Registrar un hallazgo como acción', route('matrices.create', ['acciones', 'origen' => 'auditoria', 'origen_detalle' => $detalle($a)])],
            'consulta' => fn ($q) => $q->orderByDesc('fecha')->get(),
            'resumen' => fn ($x) => [['Auditorías', $x->count(), $x->isEmpty() ? 'obligatoria una al año' : ''],
                ['Acciones abiertas de auditoría', Accion::where('origen', 'auditoria')->where('estado', 'abierta')->count(), '']],
        ];
    }

    private static function responsables(): array
    {
        $formacion = \App\Models\ResponsableSst::FORMACION;

        return [
            'modelo' => \App\Models\ResponsableSst::class, 'titulo' => 'Responsable del SG-SST', 'singular' => 'responsable', 'codigo' => 'FT-SST-RSG',
            'ayuda' => 'Quien diseña y ejecuta el SG-SST debe tener licencia en SST vigente y el curso virtual de 50 horas, con su actualización de 20 horas (Res. 0312, art. 3 a 16; Res. 4927 de 2016). Llega aviso por correo antes de cada vencimiento.',
            'campos' => [
                'trabajador_id' => ['Trabajador', 'trabajador', null, true], 'formacion' => ['Formación', 'select', $formacion, true],
                'licencia' => ['Número de licencia en SST', 'text', null, true], 'licencia_vence' => ['Licencia vigente hasta', 'date', null, true],
                'curso_50h' => ['Curso de 50 horas: fecha de aprobación', 'date', null, true], 'actualizacion_vence' => ['Actualización de 20 horas vigente hasta', 'date'],
                'designado' => ['Fecha de designación', 'date'], 'soporte_path' => ['Licencia y certificados (PDF)', 'archivo'],
                'estado' => ['Estado', 'select', ['activo' => 'Vigente', 'inactivo' => 'Ya no es el responsable'], true],
            ],
            'columnas' => [
                'Responsable' => fn ($r) => $r->trabajador->nombre, 'Formación' => fn ($r) => $formacion[$r->formacion], 'Licencia' => fn ($r) => $r->licencia,
                'Licencia vence' => fn ($r) => $r->licencia_vence, 'Curso 50 horas' => fn ($r) => $r->curso_50h, 'Actualización vence' => fn ($r) => $r->actualizacion_vence,
                'Designado' => fn ($r) => $r->designado, 'Estado' => fn ($r) => $r->estado === 'activo' ? 'Vigente' : 'Inactivo',
            ],
            'tarjeta' => function ($r) use ($formacion) {
                $v = collect([$r->licencia_vence, $r->actualizacion_vence])->filter()->min();

                return [$r->trabajador->nombre, $formacion[$r->formacion]." · licencia {$r->licencia}", $r->estado === 'inactivo' ? 'Inactivo' : ($v ? 'Vence '.$v->format('d/m/Y') : 'Sin fechas'),
                    $r->estado === 'inactivo' ? 'gray' : self::color($v)];
            },
            'consulta' => fn ($q) => $q->with('trabajador')->orderBy('estado')->latest('designado')->get(),
            'resumen' => fn ($x) => [['Responsable vigente', $x->firstWhere('estado', 'activo')?->trabajador->nombre ?? 'Sin designar', ''],
                ['Licencia vence', $x->firstWhere('estado', 'activo')?->licencia_vence?->format('d/m/Y') ?? '—', '']],
        ];
    }

    private static function mantenimientos(): array
    {
        $vehiculos = \App\Models\Vehiculo::orderBy('placa')->pluck('placa', 'id')->all();
        $tipos = ['preventivo' => 'Preventivo', 'correctivo' => 'Correctivo'];

        return [
            'modelo' => \App\Models\Mantenimiento::class, 'titulo' => 'Mantenimiento de vehículos', 'singular' => 'mantenimiento', 'codigo' => 'FT-SST-MTO', 'por_anio' => true,
            'ayuda' => 'Hoja de vida de mantenimiento de cada vehículo para el plan de seguridad vial (Res. 40595 de 2022). Las fallas de los preoperacionales se corrigen aquí.',
            'campos' => [
                'anio' => ['Año', 'number', null, true], 'vehiculo_id' => ['Vehículo', 'select', $vehiculos, true], 'fecha' => ['Fecha', 'date', null, true],
                'tipo' => ['Tipo', 'select', $tipos, true], 'kilometraje' => ['Kilometraje', 'number'], 'taller' => ['Taller o responsable', 'text'],
                'descripcion' => ['Trabajo realizado y repuestos', 'textarea', null, true], 'costo' => ['Costo', 'number'],
                'proximo_km' => ['Próximo mantenimiento (km)', 'number'], 'proxima_fecha' => ['Próximo mantenimiento (fecha)', 'date'], 'soporte_path' => ['Factura u orden (PDF o foto)', 'archivo'],
            ],
            'columnas' => [
                'Vehículo' => fn ($m) => $vehiculos[$m->vehiculo_id] ?? '—', 'Fecha' => fn ($m) => $m->fecha, 'Tipo' => fn ($m) => $tipos[$m->tipo], 'Kilometraje' => fn ($m) => $m->kilometraje,
                'Taller' => fn ($m) => $m->taller, 'Trabajo' => fn ($m) => $m->descripcion, 'Costo' => fn ($m) => $m->costo,
                'Próximo km' => fn ($m) => $m->proximo_km, 'Próxima fecha' => fn ($m) => $m->proxima_fecha,
            ],
            'pdf' => ['Vehículo', 'Fecha', 'Tipo', 'Kilometraje', 'Taller', 'Trabajo', 'Próxima fecha'],
            'tarjeta' => fn ($m) => [($vehiculos[$m->vehiculo_id] ?? '—').' · '.$tipos[$m->tipo], $m->fecha->format('d/m/Y').' · '.\Illuminate\Support\Str::limit($m->descripcion, 70),
                $m->proxima_fecha ? 'Próximo '.$m->proxima_fecha->format('d/m/Y') : 'Sin próximo', self::color($m->proxima_fecha)],
            'consulta' => fn ($q) => $q->orderByDesc('fecha')->get(),
            'resumen' => fn ($x) => [['Mantenimientos', $x->count(), ''], ['Correctivos', $x->where('tipo', 'correctivo')->count(), ''],
                ['Costo', '$'.number_format($x->sum('costo'), 0, ',', '.'), '']],
        ];
    }

    /** Rojo si ya venció, ámbar si vence en 30 días, verde si no; gris sin fecha. */
    private static function color($fecha): string
    {
        return match (true) {
            ! $fecha => 'gray', $fecha->isPast() && ! $fecha->isToday() => 'red', $fecha->lte(today()->addDays(30)) => 'amber', default => 'green',
        };
    }
}
