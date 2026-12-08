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
    public const TIPOS = ['peligros', 'legal', 'plan', 'acciones', 'brigada', 'comites', 'contratistas', 'vigilancia', 'psicosocial', 'auditorias', 'responsables', 'mantenimientos',
        'plan_pesv', 'riesgos_viales', 'metas_pesv', 'pruebas_conductor', 'comparendos', 'operacion_vial',
        'mensajes', 'formacion'];

    private const SN = ['Si' => 'Sí', 'No' => 'No'];

    public static function def(string $tipo): array
    {
        abort_unless(in_array($tipo, self::TIPOS, true), 404);

        return self::{\Illuminate\Support\Str::camel($tipo)}();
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
            // Un peligro reportado por un trabajador y verificado por SST queda enlazado a su reporte.
            'despues_guardar' => function ($p, $request) {
                if ($id = $request->integer('evento_id')) {
                    \App\Models\Evento::where('tipo', 'condicion')->whereKey($id)->update(['peligro_id' => $p->id]);
                }
            },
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
            'antes_guardar' => fn ($a) => $a->sistema = 'sst',
            'consulta' => fn ($q) => $q->where('sistema', 'sst')->with('responsable')->orderBy('mes')->orderBy('id')->get(),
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
                'sgsst_puntaje' => ['Puntaje de su autoevaluación 0312 (%)', 'number'],
                'pesv' => ['Verificado en seguridad vial: vehículos, conductores y documentos (PESV paso 18)', 'bool'], 'estado' => ['Estado', 'select', ['activo' => 'Activo', 'inactivo' => 'Inactivo'], true],
                'observaciones' => ['Observaciones', 'textarea'],
            ],
            'columnas' => [
                'Contratista' => fn ($k) => $k->nombre, 'NIT' => fn ($k) => $k->nit, 'Actividad' => fn ($k) => $k->actividad, 'Contacto' => fn ($k) => $k->contacto,
                'Teléfono' => fn ($k) => $k->telefono, 'ARL' => fn ($k) => $k->arl, 'Trabajadores' => fn ($k) => $k->trabajadores, 'Contrato hasta' => fn ($k) => $k->contrato_fin,
                'ARL hasta' => fn ($k) => $k->arl_vence, 'Póliza hasta' => fn ($k) => $k->poliza_vence, 'SG-SST (%)' => fn ($k) => $k->sgsst_puntaje, 'PESV verificado' => fn ($k) => $k->pesv ? 'Sí' : 'No', 'Estado' => fn ($k) => ucfirst($k->estado),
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
        $detalle = fn ($a) => 'Auditoría '.($a->sistema === 'pesv' ? 'del PESV ' : '').'del '.$a->fecha->format('d/m/Y');
        $origen = fn ($a) => $a->sistema === 'pesv' ? 'auditoria_pesv' : 'auditoria';

        return [
            'modelo' => \App\Models\Auditoria::class, 'titulo' => 'Auditoría interna del SG-SST', 'singular' => 'auditoría', 'codigo' => 'FT-SST-AUD', 'por_anio' => true,
            'ayuda' => 'Una vez al año como mínimo, planificada con el COPASST o el vigía y hecha por alguien competente e independiente de lo auditado (Decreto 1072, 2.2.4.6.29 y 2.2.4.6.30). Cada hallazgo se registra como acción desde la auditoría.',
            'campos' => [
                'anio' => ['Año', 'number', null, true], 'sistema' => ['Sistema auditado', 'select', ['sst' => 'SG-SST', 'pesv' => 'PESV (seguridad vial)']],
                'fecha' => ['Fecha', 'date', null, true], 'auditor' => ['Auditor (en el PESV, distinto al líder)', 'text', null, true],
                'competencia' => ['Formación o licencia del auditor', 'text'], 'copasst' => ['Se planificó con el COPASST o vigía', 'bool'],
                'alcance' => ['Alcance y criterios auditados', 'textarea', null, true], 'hallazgos' => ['Hallazgos (no conformidades y observaciones)', 'textarea'],
                'conclusiones' => ['Conclusiones', 'textarea'], 'informe_path' => ['Informe de auditoría (PDF)', 'archivo'],
            ],
            'columnas' => [
                'Sistema' => fn ($a) => $a->sistema === 'pesv' ? 'PESV' : 'SG-SST', 'Fecha' => fn ($a) => $a->fecha, 'Auditor' => fn ($a) => $a->auditor, 'Competencia' => fn ($a) => $a->competencia,
                'Con COPASST' => fn ($a) => $a->copasst ? 'Sí' : 'No', 'Alcance' => fn ($a) => $a->alcance, 'Hallazgos' => fn ($a) => $a->hallazgos,
                'Conclusiones' => fn ($a) => $a->conclusiones,
                'Acciones abiertas' => fn ($a) => Accion::where('origen', $origen($a))->where('origen_detalle', $detalle($a))->where('estado', 'abierta')->count(),
            ],
            'tarjeta' => fn ($a) => [$detalle($a), "{$a->auditor} · ".($a->copasst ? 'planificada con el COPASST' : 'sin participación del COPASST'),
                $a->informe_path ? 'Con informe' : 'Sin informe', $a->informe_path && $a->copasst ? 'green' : 'amber'],
            'antes_guardar' => fn ($a) => $a->sistema ??= 'sst',
            'enlace' => fn ($a) => ['+ Registrar un hallazgo como acción', route('matrices.create', ['acciones', 'origen' => $origen($a), 'origen_detalle' => $detalle($a)])],
            'consulta' => fn ($q) => $q->orderByDesc('fecha')->get(),
            'resumen' => fn ($x) => [['Auditorías', $x->count(), $x->isEmpty() ? 'obligatoria una al año' : ''],
                ['Acciones abiertas de auditoría', Accion::whereIn('origen', ['auditoria', 'auditoria_pesv'])->where('estado', 'abierta')->count(), '']],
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

    private static function planPesv(): array
    {
        $def = self::plan();
        $pasos = collect(Pesv::PASOS)->map(fn ($p, $n) => "Paso $n. {$p[0]}")->all();
        $def['campos']['estandar'] = ['Paso del PESV que cubre', 'select', $pasos];
        $def['campos'] = array_slice($def['campos'], 0, 4, true) + ['formacion' => ['Es capacitación en seguridad vial (cuenta para el indicador de formación)', 'bool']] + array_slice($def['campos'], 4, null, true);
        $def['columnas'] = collect($def['columnas'])->mapWithKeys(fn ($c, $k) => $k === 'Estándar' ? ['Paso' => fn ($a) => $pasos[$a->estandar] ?? $a->estandar] : [$k => $c])->all();
        $def['columnas']['Formación'] = fn ($a) => $a->formacion ? 'Sí' : 'No';

        return ['titulo' => 'Plan anual de trabajo del PESV', 'codigo' => 'FT-PESV-PAT',
            'ayuda' => 'PESV paso 9 (Res. 40595 de 2022). Lo que se marque como capacitación alimenta el indicador 11; cumplimiento = ejecutadas / programadas por trimestre.',
            'antes_guardar' => fn ($a) => $a->sistema = 'pesv',
            'consulta' => fn ($q) => $q->where('sistema', 'pesv')->with('responsable')->orderBy('mes')->orderBy('id')->get(),
        ] + $def;
    }

    private static function riesgosViales(): array
    {
        $actores = ['conductor' => 'Conductor', 'motociclista' => 'Motociclista', 'ciclista' => 'Ciclista', 'peaton' => 'Peatón', 'pasajero' => 'Pasajero'];
        $desp = ['laboral' => 'Desplazamiento laboral', 'in_itinere' => 'In itinere', 'vias_propias' => 'Vías de la empresa', 'entorno' => 'Entorno de la sede'];
        $esc = [1 => '1 - Bajo', 2 => '2 - Medio', 3 => '3 - Alto'];
        $prog = ['velocidad' => 'Gestión de la velocidad', 'fatiga' => 'Fatiga', 'distraccion' => 'Distracciones', 'alcohol' => 'Alcohol y sustancias',
            'vulnerables' => 'Actores vulnerables', 'otro' => 'Otro'];

        return [
            'modelo' => \App\Models\RiesgoVial::class, 'titulo' => 'Matriz de riesgos viales', 'singular' => 'riesgo', 'codigo' => 'FT-PESV-RV', 'por_anio' => true,
            'ayuda' => 'PESV paso 6. Nivel = exposición × probabilidad: 6 a 9 crítico, 3 a 4 moderado, 1 a 2 bajo. Los críticos se atienden con un programa (paso 8). Se actualiza cada año: el indicador 3 compara este año con el anterior.',
            'campos' => [
                'anio' => ['Año', 'number', null, true], 'actor' => ['Actor vial', 'select', $actores, true], 'desplazamiento' => ['Tipo de desplazamiento', 'select', $desp, true],
                'riesgo' => ['Riesgo', 'text', null, true], 'exposicion' => ['Exposición', 'select', $esc, true], 'probabilidad' => ['Probabilidad', 'select', $esc, true],
                'controles' => ['Controles', 'textarea'], 'programa' => ['Programa que lo gestiona (paso 8)', 'select', $prog],
            ],
            'columnas' => [
                'Riesgo' => fn ($r) => $r->riesgo, 'Actor' => fn ($r) => $actores[$r->actor], 'Desplazamiento' => fn ($r) => $desp[$r->desplazamiento],
                'Exposición' => fn ($r) => $r->exposicion, 'Probabilidad' => fn ($r) => $r->probabilidad, 'Nivel' => fn ($r) => $r->nr(), 'Valoración' => fn ($r) => $r->nivel(),
                'Controles' => fn ($r) => $r->controles, 'Programa' => fn ($r) => $prog[$r->programa] ?? '',
            ],
            'tarjeta' => fn ($r) => [$r->riesgo, $actores[$r->actor].' · '.$desp[$r->desplazamiento].($r->programa ? ' · '.$prog[$r->programa] : ''),
                $r->nivel().' ('.$r->nr().')', ['Crítico' => 'red', 'Moderado' => 'amber', 'Bajo' => 'green'][$r->nivel()]],
            'consulta' => fn ($q) => $q->get()->sortByDesc(fn ($r) => $r->nr())->values(),
            'resumen' => fn ($x) => collect(['Crítico', 'Moderado', 'Bajo'])->map(fn ($n) => [$n, $x->filter(fn ($r) => $r->nivel() === $n)->count(), 'riesgos'])->all(),
        ];
    }

    private static function metasPesv(): array
    {
        $t = [1 => 'Primer trimestre', 2 => 'Segundo trimestre', 3 => 'Tercer trimestre', 4 => 'Cuarto trimestre'];

        return [
            'modelo' => \App\Models\MetaPesv::class, 'titulo' => 'Objetivos y metas del PESV', 'singular' => 'meta', 'codigo' => 'FT-PESV-OBJ', 'por_anio' => true,
            'ayuda' => 'PESV paso 7. Cada meta se fija para un trimestre y se marca si se alcanzó: con eso se calcula el indicador 4.',
            'campos' => [
                'anio' => ['Año', 'number', null, true], 'trimestre' => ['Trimestre', 'select', $t, true], 'objetivo' => ['Objetivo', 'text', null, true],
                'meta' => ['Meta medible', 'text', null, true], 'resultado' => ['Resultado obtenido', 'text'], 'alcanzada' => ['Se alcanzó la meta', 'bool'],
            ],
            'columnas' => [
                'Trimestre' => fn ($m) => $t[$m->trimestre], 'Objetivo' => fn ($m) => $m->objetivo, 'Meta' => fn ($m) => $m->meta,
                'Resultado' => fn ($m) => $m->resultado, 'Alcanzada' => fn ($m) => $m->alcanzada ? 'Sí' : 'No',
            ],
            'tarjeta' => fn ($m) => [$m->meta, $t[$m->trimestre].' · '.$m->objetivo, $m->alcanzada ? 'Alcanzada' : ($m->resultado ? 'No alcanzada' : 'En curso'),
                $m->alcanzada ? 'green' : ($m->resultado ? 'red' : 'gray')],
            'consulta' => fn ($q) => $q->orderBy('trimestre')->get(),
            'resumen' => fn ($x) => [['Metas', $x->count(), ''], ['Alcanzadas', $x->where('alcanzada', true)->count(), '']],
        ];
    }

    private static function mensajes(): array
    {
        $m = \App\Models\Mensaje::class;

        return [
            'modelo' => $m, 'titulo' => 'Mensajes de autocuidado y pausas', 'singular' => 'mensaje', 'codigo' => 'FT-SST-MSJ',
            'ayuda' => 'Tips que aparecen al terminar un preoperacional, un ATS o un permiso de alturas, y recordatorios a una hora fija (pausas activas o visuales). Cada entrega y su confirmación quedan como evidencia de divulgación, igual que una charla, un boletín o la cartelera.',
            'campos' => [
                'tipo' => ['Cuándo aparece', 'select', $m::TIPOS, true], 'titulo' => ['Título', 'text', null, true], 'texto' => ['Mensaje', 'textarea', null, true],
                'politica' => ['Política o programa que refuerza', 'text'], 'momento' => ['Al terminar (si es un tip)', 'select', $m::MOMENTOS],
                'hora' => ['Hora (si es un recordatorio)', 'time'], 'dias' => ['Días (si es un recordatorio)', 'select', $m::DIAS],
                'grupo' => ['Para quién (si es un recordatorio)', 'select', $m::GRUPOS], 'activo' => ['Activo', 'bool'],
            ],
            'antes_guardar' => function ($x) use ($m) {
                $faltan = $x->tipo === 'tip' ? ['momento' => $x->momento] : ['hora' => $x->hora, 'dias' => $x->dias];
                foreach (array_filter($faltan, fn ($v) => ! $v) as $campo => $v) {
                    throw \Illuminate\Validation\ValidationException::withMessages([$campo => 'Este dato es obligatorio para '.mb_strtolower($m::TIPOS[$x->tipo]).'.']);
                }
                $x->grupo ??= 'todos';
            },
            'columnas' => [
                'Título' => fn ($x) => $x->titulo, 'Mensaje' => fn ($x) => $x->texto, 'Política' => fn ($x) => $x->politica,
                'Cuándo' => fn ($x) => $x->tipo === 'tip' ? 'Al terminar: '.$m::MOMENTOS[$x->momento] : $x->hora.' · '.$m::DIAS[$x->dias].' · '.$m::GRUPOS[$x->grupo],
                'Activo' => fn ($x) => $x->activo ? 'Sí' : 'No', 'Entregas' => fn ($x) => $x->entregas()->count(),
            ],
            'tarjeta' => fn ($x) => [$x->titulo, $x->tipo === 'tip' ? 'Al terminar: '.$m::MOMENTOS[$x->momento] : $x->hora.' · '.$m::DIAS[$x->dias].' · '.$m::GRUPOS[$x->grupo],
                $x->activo ? 'Activo' : 'Inactivo', $x->activo ? 'green' : 'gray'],
            'consulta' => fn ($q) => $q->orderBy('tipo')->orderBy('momento')->orderBy('hora')->get(),
            'resumen' => fn ($x) => [['Tips', $x->where('tipo', 'tip')->where('activo', true)->count(), 'activos'], ['Recordatorios', $x->where('tipo', 'pausa')->where('activo', true)->count(), 'activos'],
                ['Entregas del mes', \App\Models\MensajeEntrega::where('entregado_at', '>=', now()->startOfMonth())->count(), ''],
                ['Confirmadas del mes', \App\Models\MensajeEntrega::where('entregado_at', '>=', now()->startOfMonth())->whereNotNull('leido_at')->count(), '']],
            'extra' => ['Entregas (evidencia de divulgación)', 'mensajes.entregas'],
        ];
    }

    private static function formacion(): array
    {
        $f = \App\Models\Formacion::class;
        $chip = fn ($x) => ! $x->vence ? ['Sin vencimiento', 'gray'] : ($x->vence->isPast() && ! $x->vence->isToday() ? ['Vencido', 'red']
            : ($x->vence->lte(today()->addDays(30)) ? ['Vence en '.today()->diffInDays($x->vence).' días', 'amber'] : ['Vigente', 'green']));

        return [
            'modelo' => $f, 'titulo' => 'Matriz de formación y competencias', 'singular' => 'formación', 'codigo' => 'FT-SST-MFC', 'privado' => true,
            'ayuda' => 'Inducción, reinducción, cursos de alturas, capacitaciones y certificados de cada trabajador (Decreto 1072, 2.2.4.6.11). Lo que tiene vencimiento entra en las alertas diarias; un curso de alturas actualiza la ficha del trabajador. Solo la ve SST.',
            'campos' => [
                'trabajador_id' => ['Trabajador', 'trabajador', null, true], 'tipo' => ['Tipo', 'select', $f::TIPOS, true], 'nombre' => ['Tema o nombre del curso', 'text'],
                'entidad' => ['Entidad o instructor', 'text'], 'fecha' => ['Fecha', 'date', null, true], 'horas' => ['Horas', 'number'],
                'vence' => ['Vence', 'date'], 'soporte_path' => ['Certificado o soporte', 'archivo'],
            ],
            'despues_guardar' => function ($x) use ($f) {
                $t = $x->trabajador;
                if (in_array($x->tipo, $f::ALTURAS, true) && $x->vence && (! $t->alturas_certificado_vence || $x->vence->gt($t->alturas_certificado_vence))) {
                    $t->update(['alturas_certificado_vence' => $x->vence]);
                }
            },
            'columnas' => [
                'Trabajador' => fn ($x) => $x->trabajador->nombre, 'Cédula' => fn ($x) => $x->trabajador->cedula, 'Cargo' => fn ($x) => $x->trabajador->cargo,
                'Tipo' => fn ($x) => $f::TIPOS[$x->tipo], 'Tema' => fn ($x) => $x->nombre, 'Entidad' => fn ($x) => $x->entidad, 'Fecha' => fn ($x) => $x->fecha,
                'Horas' => fn ($x) => $x->horas, 'Vence' => fn ($x) => $x->vence, 'Estado' => fn ($x) => $chip($x)[0],
            ],
            'tarjeta' => fn ($x) => [$x->trabajador->nombre, $f::TIPOS[$x->tipo].($x->nombre ? ' · '.$x->nombre : '').' · '.$x->fecha->format('d/m/Y'), ...$chip($x)],
            'consulta' => fn ($q) => $q->with('trabajador')->orderByRaw('vence is null')->orderBy('vence')->orderByDesc('fecha')->get(),
            'resumen' => fn ($x) => [['Registros', $x->count(), ''], ['Vencidos', $x->filter(fn ($y) => $chip($y)[1] === 'red')->count(), ''],
                ['Vencen en 30 días', $x->filter(fn ($y) => $chip($y)[1] === 'amber')->count(), ''],
                ['Horas del año', $x->filter(fn ($y) => $y->fecha->year === now()->year)->sum('horas'), '']],
            'extra' => ['Consolidado por trabajador', 'formacion.consolidado'],
        ];
    }

    private static function pruebasConductor(): array
    {
        $tipos = ['alcoholimetria' => 'Alcoholimetría aleatoria', 'sustancias' => 'Prueba de sustancias psicoactivas', 'laboratorio' => 'Examen de sangre y orina (anual)',
            'teorica' => 'Prueba teórica de conducción', 'practica' => 'Prueba práctica de conducción'];
        $res = ['negativo' => 'Negativo / aprobada', 'positivo' => 'Positivo / no aprobada'];

        return [
            'modelo' => \App\Models\PruebaConductor::class, 'titulo' => 'Pruebas a conductores', 'singular' => 'prueba', 'codigo' => 'FT-PESV-PRU', 'por_anio' => true,
            'ayuda' => 'PESV pasos 8 y 10: pruebas aleatorias de alcohol y sustancias, examen anual de laboratorio y pruebas de competencia. Un positivo impide conducir y abre el protocolo de la empresa.',
            'campos' => [
                'anio' => ['Año', 'number', null, true], 'trabajador_id' => ['Conductor', 'trabajador', null, true], 'fecha' => ['Fecha', 'date', null, true],
                'tipo' => ['Prueba', 'select', $tipos, true], 'resultado' => ['Resultado', 'select', $res, true],
                'observaciones' => ['Observaciones', 'textarea'], 'soporte_path' => ['Soporte (PDF o foto)', 'archivo'],
            ],
            'columnas' => [
                'Conductor' => fn ($p) => $p->trabajador->nombre, 'Cédula' => fn ($p) => $p->trabajador->cedula, 'Fecha' => fn ($p) => $p->fecha,
                'Prueba' => fn ($p) => $tipos[$p->tipo], 'Resultado' => fn ($p) => $res[$p->resultado], 'Observaciones' => fn ($p) => $p->observaciones,
            ],
            'tarjeta' => fn ($p) => [$p->trabajador->nombre, $tipos[$p->tipo].' · '.$p->fecha->format('d/m/Y'), $res[$p->resultado], $p->resultado === 'positivo' ? 'red' : 'green'],
            'consulta' => fn ($q) => $q->with('trabajador')->orderByDesc('fecha')->get(),
            'resumen' => fn ($x) => [['Pruebas', $x->count(), ''], ['Positivas', $x->where('resultado', 'positivo')->count(), ''],
                ['Conductores probados', $x->pluck('trabajador_id')->unique()->count(), 'de '.Pesv::conductores()->count()]],
        ];
    }

    private static function comparendos(): array
    {
        $vehiculos = \App\Models\Vehiculo::orderBy('placa')->pluck('placa', 'id')->all();
        $estados = ['pendiente' => 'Pendiente de pago', 'pagado' => 'Pagado', 'curso' => 'Con curso de descuento', 'impugnado' => 'Impugnado'];

        return [
            'modelo' => \App\Models\Comparendo::class, 'titulo' => 'Infracciones de tránsito (comparendos)', 'singular' => 'comparendo', 'codigo' => 'FT-PESV-INF', 'por_anio' => true,
            'ayuda' => 'PESV pasos 5, 11 y 20: cantidad, tipo y estado de pago de las infracciones de cada conductor. Se consultan en el SIMIT; el reporte anual pide el número por código.',
            'campos' => [
                'anio' => ['Año', 'number', null, true], 'trabajador_id' => ['Conductor', 'trabajador', null, true], 'vehiculo_id' => ['Vehículo', 'select', $vehiculos],
                'fecha' => ['Fecha de la infracción', 'date', null, true], 'codigo' => ['Código de la infracción (p. ej. C29)', 'text', null, true],
                'descripcion' => ['Descripción', 'text'], 'valor' => ['Valor', 'number'], 'estado' => ['Estado', 'select', $estados, true],
                'soporte_path' => ['Soporte (PDF o foto)', 'archivo'],
            ],
            'antes_guardar' => fn ($c) => $c->codigo = strtoupper(trim($c->codigo)),
            'columnas' => [
                'Conductor' => fn ($c) => $c->trabajador->nombre, 'Cédula' => fn ($c) => $c->trabajador->cedula, 'Vehículo' => fn ($c) => $vehiculos[$c->vehiculo_id] ?? '',
                'Fecha' => fn ($c) => $c->fecha, 'Código' => fn ($c) => $c->codigo, 'Descripción' => fn ($c) => $c->descripcion, 'Valor' => fn ($c) => $c->valor,
                'Estado' => fn ($c) => $estados[$c->estado],
            ],
            'tarjeta' => fn ($c) => [$c->trabajador->nombre.' · '.$c->codigo, $c->fecha->format('d/m/Y').($c->vehiculo_id ? ' · '.($vehiculos[$c->vehiculo_id] ?? '') : '').($c->descripcion ? ' · '.$c->descripcion : ''),
                $estados[$c->estado], $c->estado === 'pendiente' ? 'red' : ($c->estado === 'pagado' ? 'green' : 'amber')],
            'consulta' => fn ($q) => $q->with('trabajador')->orderByDesc('fecha')->get(),
            'resumen' => fn ($x) => [['Infracciones', $x->count(), $x->groupBy('codigo')->map->count()->sortDesc()->map(fn ($n, $k) => "$k: $n")->take(3)->implode(' · ')],
                ['Pendientes de pago', $x->where('estado', 'pendiente')->count(), '']],
        ];
    }

    private static function operacionVial(): array
    {
        $meses = array_combine(range(1, 12), ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']);

        return [
            'modelo' => \App\Models\OperacionVial::class, 'titulo' => 'Control mensual de la operación vial', 'singular' => 'mes', 'codigo' => 'FT-PESV-OPE', 'por_anio' => true,
            'antes_guardar' => fn ($o) => \App\Models\OperacionVial::where(['anio' => $o->anio, 'mes' => $o->mes])->where('id', '!=', $o->id ?? 0)->exists()
                ? throw \Illuminate\Validation\ValidationException::withMessages(['mes' => 'Ese mes ya está registrado; edítalo en la lista.']) : null,
            'ayuda' => 'PESV paso 20: datos del mes que no salen solos de la app (jornadas, desplazamientos y velocidad, de las planillas o del GPS). Los km y las inspecciones salen de los preoperacionales.',
            'campos' => [
                'anio' => ['Año', 'number', null, true], 'mes' => ['Mes', 'select', $meses, true],
                'dias_conductor' => ['Días trabajados por todos los conductores', 'number', null, true], 'excesos_jornada' => ['Días con exceso de la jornada máxima', 'number', null, true],
                'dias_vehiculo' => ['Vehículo-días en operación (para el indicador de preoperacionales)', 'number', null, true],
                'desplazamientos' => ['Desplazamientos laborales del mes', 'number'], 'excesos_velocidad' => ['Desplazamientos con exceso del límite de velocidad', 'number'],
                'vehiculos_laborales' => ['Vehículos usados en desplazamientos laborales', 'number'], 'vehiculos_velocidad' => ['De ellos, incluidos en el programa de velocidad', 'number'],
                'observaciones' => ['Observaciones', 'textarea'],
            ],
            'columnas' => [
                'Mes' => fn ($o) => $meses[$o->mes], 'Días conductor' => fn ($o) => $o->dias_conductor, 'Excesos de jornada' => fn ($o) => $o->excesos_jornada,
                'Vehículo-días' => fn ($o) => $o->dias_vehiculo, 'Desplazamientos' => fn ($o) => $o->desplazamientos, 'Excesos de velocidad' => fn ($o) => $o->excesos_velocidad,
                'Vehículos laborales' => fn ($o) => $o->vehiculos_laborales, 'En programa de velocidad' => fn ($o) => $o->vehiculos_velocidad, 'Observaciones' => fn ($o) => $o->observaciones,
            ],
            'tarjeta' => fn ($o) => [$meses[$o->mes], "{$o->dias_conductor} días-conductor · {$o->excesos_jornada} excesos de jornada · {$o->dias_vehiculo} vehículo-días",
                $o->excesos_velocidad ? "{$o->excesos_velocidad} excesos de velocidad" : 'Sin excesos de velocidad', $o->excesos_jornada || $o->excesos_velocidad ? 'amber' : 'green'],
            'consulta' => fn ($q) => $q->orderBy('mes')->get(),
            'resumen' => fn ($x) => [['Meses registrados', $x->count(), 'de 12'], ['Excesos de jornada', $x->sum('excesos_jornada'), ''],
                ['Excesos de velocidad', $x->sum('excesos_velocidad'), '']],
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
