<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * Motor de formatos: interpreta la definición JSON de una plantilla.
 *
 * definicion = ['secciones' => [[
 *     'titulo' => '...',
 *     'escala' => ['opciones' => [...], 'fallas' => [...], 'alertas' => [...]],   // para campos tipo check
 *     'campos' => [[ 'id', 'label', 'tipo', 'opciones'?, 'fallas'?, 'alertas'?, 'critico'?, 'requerido'?, 'memoria'?, 'ayuda'? ]],
 * ]]]
 */
class Formato
{
    public const TIPOS = [
        'check' => 'Ítem de inspección (escala de la sección)',
        'select' => 'Selección única',
        'multi' => 'Selección múltiple',
        'text' => 'Texto corto',
        'textarea' => 'Texto largo',
        'number' => 'Número',
        'date' => 'Fecha',
        'time' => 'Hora',
        'trabajadores' => 'Trabajadores (firman)',
        'persona' => 'Responsable (firma)',
        'pasos' => 'Paso a paso (peligros y controles)',
        'archivo' => 'Fotos o archivos de evidencia',
        'actividad' => 'Actividad del plan anual de trabajo',
    ];

    public const ARCHIVOS = 'jpg,jpeg,png,webp,heic,pdf';

    public const FLUJOS = [
        'aprobacion' => 'Firmas y luego aprobación del supervisor o SST',
        'firmas' => 'Las firmas son la aprobación',
        'registro' => 'Queda enviado al guardarlo (sin aprobación)',
    ];

    /**
     * Campos del sistema: los usan los reportes, el PESV, el ausentismo, la matriz de formación o el enlace ATS ↔ permiso.
     * La empresa puede cambiarles el texto, la ayuda o moverlos, pero no quitarlos ni cambiarles el tipo; si se indican
     * opciones, esas deben seguir existiendo (las demás se pueden agregar o quitar). Clave del formato o prefijo con %.
     */
    public const SISTEMA = [
        'preop_%' => [
            'mantenimiento' => ['tipo' => 'select', 'opciones' => ['No', 'Preventivo', 'Correctivo'], 'para' => 'la hoja de vida del vehículo'],
            'mant_detalle' => ['tipo' => 'textarea', 'para' => 'la hoja de vida del vehículo'],
            'mant_evidencia' => ['tipo' => 'archivo', 'para' => 'la hoja de vida del vehículo'],
        ],
        'ats' => [
            'ejecutores' => ['tipo' => 'trabajadores', 'para' => 'las firmas y el enlace con el permiso de alturas'],
            'permisos' => ['tipo' => 'multi', 'opciones' => ['Trabajo en alturas'], 'para' => 'el enlace con el permiso de alturas'],
        ],
        'alturas' => [
            'trabajadores' => ['tipo' => 'trabajadores', 'para' => 'las firmas, la verificación de aptitud y el enlace con el ATS'],
        ],
        'permiso' => [
            'empleado' => ['tipo' => 'persona', 'para' => 'el ausentismo y el reporte de cumplimiento'],
            'fecha_permiso' => ['tipo' => 'date', 'para' => 'el ausentismo y el reporte de cumplimiento'],
            'modalidad' => ['tipo' => 'select', 'opciones' => ['Horas', 'Días'], 'para' => 'el cálculo de horas y días'],
            'hora_salida' => ['tipo' => 'time', 'para' => 'el cálculo de horas'],
            'hora_regreso' => ['tipo' => 'time', 'para' => 'el cálculo de horas'],
            'desde' => ['tipo' => 'date', 'para' => 'el cálculo de días y el reporte de cumplimiento'],
            'hasta' => ['tipo' => 'date', 'para' => 'el cálculo de días y el reporte de cumplimiento'],
            'total_horas' => ['tipo' => 'number', 'para' => 'el ausentismo'],
            'total_dias' => ['tipo' => 'number', 'para' => 'el ausentismo'],
            'motivo' => ['tipo' => 'select', 'para' => 'el ausentismo'],
            'remunerado' => ['tipo' => 'select', 'para' => 'el ausentismo'],
        ],
        'capacitacion' => [
            'categoria' => ['tipo' => 'select', 'para' => 'el PESV y los filtros de capacitaciones'],
            'actividad_plan' => ['tipo' => 'actividad', 'para' => 'el plan anual de trabajo'],
            'tema' => ['tipo' => 'text', 'para' => 'la matriz de formación'],
            'tipo' => ['tipo' => 'select', 'para' => 'la matriz de formación'],
            'fecha' => ['tipo' => 'date', 'para' => 'la matriz de formación'],
            'duracion' => ['tipo' => 'number', 'para' => 'la matriz de formación'],
            'programados' => ['tipo' => 'number', 'para' => 'los indicadores de cobertura'],
            'asistentes' => ['tipo' => 'trabajadores', 'para' => 'la matriz de formación y el PESV'],
            'facilitador' => ['tipo' => 'persona', 'para' => 'la ejecución del plan anual'],
        ],
        'sociodemografica' => [
            'trabajador' => ['tipo' => 'persona', 'para' => 'el perfil sociodemográfico'],
            'transporte' => ['tipo' => 'select', 'para' => 'el PESV (actores viales)'],
        ],
        'simulacro' => [
            'amenaza' => ['tipo' => 'select', 'para' => 'el PESV'],
        ],
    ];

    /** Campos del sistema de un formato. */
    public static function sistema(string $clave): array
    {
        $out = [];
        foreach (self::SISTEMA as $patron => $campos) {
            if (str_ends_with($patron, '%') ? str_starts_with($clave, rtrim($patron, '%')) : $clave === $patron) {
                $out += $campos;
            }
        }

        return $out;
    }

    /** Formatos enlazados: al crear uno desde el otro se traen las respuestas de los campos con el mismo identificador. */
    public const ENLACES = ['ats' => 'alturas', 'alturas' => 'ats'];

    /** Identificadores distintos que igual se traen entre ATS y permiso de alturas. */
    public const EQUIVALENTES = ['ejecutores' => 'trabajadores', 'trabajadores' => 'ejecutores', 'descripcion' => 'procedimiento', 'procedimiento' => 'descripcion'];

    /** Campos que se recuerdan del último registro si la plantilla no dice lo contrario. */
    private const MEMORIA_POR_DEFECTO = ['check', 'multi', 'trabajadores', 'persona', 'pasos'];

    private const REQUERIDO_POR_DEFECTO = ['check', 'select', 'trabajadores'];

    /** @return array<int, array> campos con 'seccion' (índice) y defaults aplicados */
    public static function campos(array $def): array
    {
        $out = [];
        foreach ($def['secciones'] ?? [] as $i => $sec) {
            foreach ($sec['campos'] ?? [] as $c) {
                $c['seccion'] = $i;
                $c['memoria'] ??= in_array($c['tipo'], self::MEMORIA_POR_DEFECTO, true);
                $c['requerido'] ??= in_array($c['tipo'], self::REQUERIDO_POR_DEFECTO, true);
                if ($c['tipo'] === 'check') {
                    $esc = $sec['escala'] ?? [];
                    $c['opciones'] ??= $esc['opciones'] ?? ['Cumple', 'No cumple'];
                    $c['fallas'] ??= $esc['fallas'] ?? [];
                    $c['alertas'] ??= $esc['alertas'] ?? [];
                }
                $c['fallas'] ??= [];
                $c['alertas'] ??= [];
                $out[] = $c;
            }
        }

        return $out;
    }

    /**
     * Orden en pantalla de los campos de una sección, barajando solo las preguntas (tipo check).
     * Los demás campos (fechas, responsables, textos) conservan su lugar, y un campo condicional ('si') va siempre
     * justo después del campo del que depende. Lo guardado y lo exportado siguen el orden oficial del formato.
     */
    public static function barajar(array $campos): array
    {
        $grupos = [];
        $donde = [];
        foreach (array_values($campos) as $c) {
            $padre = $c['si'][0] ?? null;
            if ($padre !== null && isset($donde[$padre])) {
                $grupos[$donde[$padre]][] = $c;
                $donde[$c['id']] = $donde[$padre];
                continue;
            }
            $donde[$c['id']] = count($grupos);
            $grupos[] = [$c];
        }
        $movibles = array_keys(array_filter($grupos, fn ($g) => $g[0]['tipo'] === 'check'));
        $nuevo = $movibles;
        shuffle($nuevo);
        $out = $grupos;
        foreach ($movibles as $k => $pos) {
            $out[$pos] = $grupos[$nuevo[$k]];
        }

        return array_merge(...($out ?: [[]]));
    }

    /** Opciones efectivas de un campo tipo check (las de la escala de su sección). */
    private static function conEscala(array $c, array $def): array
    {
        if (($c['tipo'] ?? '') === 'check' && ! isset($c['opciones'])) {
            foreach ($def['secciones'] ?? [] as $s) {
                if (collect($s['campos'] ?? [])->contains('id', $c['id'])) {
                    $c['opciones'] = $s['escala']['opciones'] ?? ['Cumple', 'No cumple'];
                }
            }
        }

        return $c;
    }

    public static function reglas(array $def): array
    {
        $r = [];
        foreach (self::campos($def) as $c) {
            if (! empty($c['calculado'])) {
                continue;
            }
            // 'si' => [campo, valor o valores]: obligatorio solo cuando ese otro campo tiene ese valor.
            $base = ! $c['requerido'] ? ['nullable']
                : (isset($c['si']) ? ['required_if:r.'.$c['si'][0].','.implode(',', (array) $c['si'][1]), 'nullable'] : ['required']);
            $k = 'r.'.$c['id'];
            switch ($c['tipo']) {
                case 'check':
                case 'select':
                    $r[$k] = [...$base, Rule::in($c['opciones'] ?? [])];
                    $r['r.'.$c['id'].'__obs'] = ['nullable', 'string', 'max:500'];
                    break;
                case 'multi':
                    $r[$k] = [...$base, 'array'];
                    $r[$k.'.*'] = ['string', 'max:150'];
                    break;
                case 'trabajadores':
                    $r[$k] = [...$base, 'array'];
                    $r[$k.'.*'] = ['integer'];
                    break;
                case 'persona':
                case 'actividad':
                    $r[$k] = [...$base, 'integer'];
                    break;
                case 'archivo':
                    $r[$k] = [...$base, 'array', 'max:6'];
                    $r[$k.'.*'] = ['file', 'mimes:'.self::ARCHIVOS, 'max:10240'];
                    break;
                case 'number':
                    $r[$k] = [...$base, 'numeric', 'min:0', 'max:99999999'];
                    break;
                case 'date':
                    $r[$k] = [...$base, 'date'];
                    break;
                case 'time':
                    $r[$k] = [...$base, 'date_format:H:i'];
                    break;
                case 'pasos':
                    $r[$k] = [...$base, 'array', 'max:30'];
                    $r[$k.'.*.paso'] = ['nullable', 'string', 'max:500'];
                    $r[$k.'.*.peligros'] = ['nullable', 'string', 'max:300'];
                    $r[$k.'.*.controles'] = ['nullable', 'string', 'max:500'];
                    break;
                case 'textarea':
                    $r[$k] = [...$base, 'string', 'max:3000'];
                    break;
                default:
                    $r[$k] = [...$base, 'string', 'max:255'];
            }
        }

        return $r;
    }

    /** Nombres legibles para los mensajes de validación. */
    public static function atributos(array $def): array
    {
        $out = [];
        foreach (self::campos($def) as $c) {
            $out['r.'.$c['id']] = '«'.$c['label'].'»';
            $out['r.'.$c['id'].'__obs'] = 'observación de «'.$c['label'].'»';
        }

        return $out;
    }

    /** Deja solo las claves definidas por la plantilla (más observaciones). */
    public static function limpiar(array $def, array $entrada): array
    {
        $out = [];
        foreach (self::campos($def) as $c) {
            $id = $c['id'];
            $v = $entrada[$id] ?? null;
            if ($c['tipo'] === 'pasos' && is_array($v)) {
                $v = array_values(array_filter($v, fn ($p) => trim(($p['paso'] ?? '').($p['controles'] ?? '')) !== ''));
            }
            if ($c['tipo'] === 'trabajadores' && is_array($v)) {
                $v = array_values(array_unique(array_map('intval', $v)));
            }
            // Los archivos los guarda el controlador; lo oculto por una condición no se guarda.
            if ($c['tipo'] === 'archivo' || (isset($c['si']) && ! in_array($entrada[$c['si'][0]] ?? null, (array) $c['si'][1], true))) {
                $v = null;
            }
            $out[$id] = $v;
            if (! empty($entrada[$id.'__obs'])) {
                $out[$id.'__obs'] = $entrada[$id.'__obs'];
            }
        }

        return $out;
    }

    /**
     * Revisa fallas y alertas.
     *
     * @return array{alertas: array, no_apto: bool, faltan_obs: array}
     */
    public static function evaluar(array $def, array $resp): array
    {
        $alertas = [];
        $noApto = false;
        $faltanObs = [];
        foreach (self::campos($def) as $c) {
            $v = $resp[$c['id']] ?? null;
            $esFalla = in_array($v, $c['fallas'], true);
            if (! $esFalla && ! in_array($v, $c['alertas'], true)) {
                continue;
            }
            $critico = $esFalla && ! empty($c['critico']);
            $noApto = $noApto || $critico;
            $obs = trim($resp[$c['id'].'__obs'] ?? '');
            if ($obs === '') {
                $faltanObs[] = $c['id'];
            }
            $alertas[] = ['campo' => $c['id'], 'label' => $c['label'], 'valor' => $v, 'obs' => $obs, 'critico' => $critico, 'falla' => $esFalla];
        }

        return ['alertas' => $alertas, 'no_apto' => $noApto, 'faltan_obs' => $faltanObs];
    }

    /** Valores recordados del último registro, solo de los campos con memoria. */
    public static function memoria(array $def, ?array $ultimo): array
    {
        if (! $ultimo) {
            return [];
        }
        $out = [];
        foreach (self::campos($def) as $c) {
            if ($c['memoria'] && array_key_exists($c['id'], $ultimo)) {
                $out[$c['id']] = $ultimo[$c['id']];
                if (isset($ultimo[$c['id'].'__obs'])) {
                    $out[$c['id'].'__obs'] = $ultimo[$c['id'].'__obs'];
                }
            }
        }

        return $out;
    }

    /** @return array<int, array{trabajador_id:int, rol:string}> quiénes deben firmar según lo diligenciado */
    public static function firmantes(array $def, array $resp): array
    {
        $out = [];
        foreach (self::campos($def) as $c) {
            if (($c['firma'] ?? true) === false) {
                continue;
            }
            $rol = $c['rol_firma'] ?? $c['label'];
            if ($c['tipo'] === 'trabajadores') {
                foreach ((array) ($resp[$c['id']] ?? []) as $id) {
                    $out[] = ['trabajador_id' => (int) $id, 'rol' => $rol];
                }
            } elseif ($c['tipo'] === 'persona' && ! empty($resp[$c['id']])) {
                $out[] = ['trabajador_id' => (int) $resp[$c['id']], 'rol' => $rol];
            }
        }

        return $out;
    }

    /** Respuesta de un campo como texto plano (exportaciones). $nombres: id de trabajador => nombre. */
    public static function texto(array $c, array $resp, $nombres): string
    {
        $v = $resp[$c['id']] ?? null;
        $t = match (true) {
            $v === null || $v === '' || $v === [] => '',
            $c['tipo'] === 'trabajadores' => collect($v)->map(fn ($id) => $nombres[$id] ?? "#$id")->implode(', '),
            $c['tipo'] === 'persona' => $nombres[$v] ?? "#$v",
            $c['tipo'] === 'archivo' => collect($v)->pluck('nombre')->implode(', '),
            $c['tipo'] === 'actividad' => $resp[$c['id'].'__txt'] ?? "#$v",
            $c['tipo'] === 'pasos' => collect($v)->map(fn ($p, $i) => ($i + 1).'. '.($p['paso'] ?? '').' [peligros: '.($p['peligros'] ?? '').'] controles: '.($p['controles'] ?? ''))->implode("\n"),
            is_array($v) => implode(', ', $v),
            default => (string) $v,
        };
        if (! empty($resp[$c['id'].'__obs'])) {
            $t .= ' — Obs.: '.$resp[$c['id'].'__obs'];
        }

        return $t;
    }

    /** Valida la estructura de una definición editada en el constructor. Devuelve errores. Con $clave, revisa también los campos del sistema. */
    public static function errores(array $def, ?string $clave = null): array
    {
        $err = [];
        $ids = [];
        if (isset($def['flujo']) && ! isset(self::FLUJOS[$def['flujo']])) {
            $err[] = 'El flujo de aprobación no es válido.';
        }
        if (isset($def['crean']) && (! is_array($def['crean']) || array_diff($def['crean'], array_keys(\App\Models\User::ROLES)))) {
            $err[] = 'Los roles que diligencian el formato no son válidos.';
        }
        if (empty($def['secciones'])) {
            $err[] = 'La plantilla necesita al menos una sección.';
        }
        foreach ($def['secciones'] ?? [] as $i => $s) {
            if (trim($s['titulo'] ?? '') === '') {
                $err[] = 'La sección '.($i + 1).' no tiene título.';
            }
            foreach ($s['campos'] ?? [] as $c) {
                if (! preg_match('/^[a-z0-9_]{1,40}$/', $c['id'] ?? '')) {
                    $err[] = 'Identificador inválido en «'.($c['label'] ?? '?').'» (solo minúsculas, números y _).';
                }
                if (isset($ids[$c['id'] ?? ''])) {
                    $err[] = 'Identificador repetido: '.$c['id'];
                }
                $ids[$c['id'] ?? ''] = true;
                if (! isset(self::TIPOS[$c['tipo'] ?? ''])) {
                    $err[] = 'Tipo inválido en «'.($c['label'] ?? '?').'».';
                }
                if (in_array($c['tipo'] ?? '', ['select', 'multi'], true) && empty($c['opciones'])) {
                    $err[] = '«'.($c['label'] ?? '?').'» necesita opciones.';
                }
                if (trim($c['label'] ?? '') === '') {
                    $err[] = 'Hay una pregunta sin texto en la sección '.($i + 1).'.';
                }
            }
        }
        // Condiciones: el campo del que dependen debe existir y ser de selección (se muestran según la opción marcada).
        $todos = collect($def['secciones'] ?? [])->flatMap(fn ($s) => $s['campos'] ?? [])->keyBy('id');
        foreach ($todos as $c) {
            if (! isset($c['si'])) {
                continue;
            }
            $o = $todos[$c['si'][0] ?? ''] ?? null;
            if (! $o || ! in_array($o['tipo'] ?? '', ['select', 'check'], true) || empty($c['si'][1])) {
                $err[] = 'La condición de «'.($c['label'] ?? '?').'» debe depender de una pregunta de selección y tener al menos una respuesta.';
            }
        }
        if ($clave) {
            $campos = $todos->map(fn ($c, $id) => self::conEscala($c, $def));
            foreach (self::sistema($clave) as $id => $req) {
                $c = $campos[$id] ?? null;
                if (! $c) {
                    $err[] = "No se puede quitar el campo «{$id}»: lo usa {$req['para']}. Puedes cambiarle el texto.";
                } elseif (($c['tipo'] ?? '') !== $req['tipo']) {
                    $err[] = "No se puede cambiar el tipo de «{$c['label']}»: lo usa {$req['para']}.";
                } elseif ($falta = array_diff($req['opciones'] ?? [], $c['opciones'] ?? [])) {
                    $err[] = "«{$c['label']}» debe conservar las opciones: ".implode(', ', $falta).". Lo usa {$req['para']}.";
                }
            }
        }

        return $err;
    }
}
