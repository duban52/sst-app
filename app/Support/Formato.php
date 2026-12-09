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

    /** Valida la estructura de una definición editada en el constructor. Devuelve errores. */
    public static function errores(array $def): array
    {
        $err = [];
        $ids = [];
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
            }
        }

        return $err;
    }
}
