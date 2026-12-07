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
    public const TIPOS = ['peligros', 'legal', 'plan', 'acciones'];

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
}
