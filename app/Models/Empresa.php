<?php

namespace App\Models;

use App\Support\MatrizLegalBase;
use App\Support\PlantillasBase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Empresa extends Model
{
    use SoftDeletes;

    protected $attributes = ['activo' => true, 'clase_riesgo' => 1];

    protected $guarded = ['id'];

    protected $casts = ['activo' => 'boolean', 'ajustes' => 'array'];

    /** Color estándar de la aplicación (el azul de siempre): se usa cuando la empresa no elige uno. */
    public const COLOR_ESTANDAR = '#1d4ed8';

    /** Opciones por empresa y su valor estándar. Lo que la empresa no cambie sigue con este valor. */
    public const AJUSTES = [
        'nombre_corto' => null,          // nombre que se muestra en la barra superior (si no, la razón social)
        'encabezado' => 'SISTEMA DE GESTIÓN DE SEGURIDAD Y SALUD EN EL TRABAJO', // texto central del encabezado de documentos
        'pie' => null,                   // nota al pie de los PDF (p. ej. "Documento controlado. Prohibida su copia")
        'jornada' => 'lun-sab',          // jornada por defecto del reporte de cumplimiento del preoperacional
        'festivos' => true,              // en ese reporte, los festivos no se exigen
    ];

    protected static function booted(): void
    {
        // Cada empresa nueva arranca con los formatos base, que luego puede editar.
        static::created(function (Empresa $e) { PlantillasBase::crearPara($e); MatrizLegalBase::crearPara($e); \App\Support\Mensajes::crearPara($e); });
    }

    /** Estándares mínimos aplicables según la Resolución 0312 de 2019. */
    public function estandaresAplicables(int $trabajadores): int
    {
        if ($this->clase_riesgo >= 4 || $trabajadores > 50) {
            return 60;
        }

        return $trabajadores <= 10 ? 7 : 21;
    }

    /** Opción de la empresa, o su valor estándar. */
    public function ajuste(string $clave): mixed
    {
        return array_key_exists($clave, $this->ajustes ?? []) && $this->ajustes[$clave] !== null && $this->ajustes[$clave] !== ''
            ? $this->ajustes[$clave] : self::AJUSTES[$clave] ?? null;
    }

    /** Nombre para la barra superior. */
    public function nombreVisible(): string
    {
        return $this->ajuste('nombre_corto') ?: $this->nombre;
    }

    /**
     * Tonos de la marca que usa toda la interfaz (variables --color-marca-*): 600 es el color principal,
     * 700 el secundario (botón al pasar el mouse, degradados) y 50 un fondo suave derivado del principal.
     *
     * @return array{50: string, 600: string, 700: string}
     */
    public function paleta(): array
    {
        $p = $this->color_primario ?: self::COLOR_ESTANDAR;
        if (! $this->color_primario && ! $this->color_secundario) {
            return ['50' => '#eff6ff', '600' => self::COLOR_ESTANDAR, '700' => '#1e40af'];
        }

        return ['50' => self::mezclar($p, '#ffffff', 0.92), '600' => $p, '700' => $this->color_secundario ?: self::mezclar($p, '#000000', 0.2)];
    }

    /** ¿La empresa cambió algo de la marca? */
    public function tieneMarca(): bool
    {
        return (bool) ($this->color_primario || $this->color_secundario);
    }

    /** Logo como data URI para los PDF (dompdf no lee archivos privados ni URLs). */
    public function logoDataUri(): ?string
    {
        if (! $this->logo_path || ! \Illuminate\Support\Facades\Storage::exists($this->logo_path)) {
            return null;
        }
        $mime = \Illuminate\Support\Facades\Storage::mimeType($this->logo_path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode(\Illuminate\Support\Facades\Storage::get($this->logo_path));
    }

    /** Mezcla dos colores #rrggbb; $t es la proporción del segundo. */
    public static function mezclar(string $a, string $b, float $t): string
    {
        [$r1, $g1, $b1] = sscanf($a, '#%02x%02x%02x');
        [$r2, $g2, $b2] = sscanf($b, '#%02x%02x%02x');

        return sprintf('#%02x%02x%02x', round($r1 + ($r2 - $r1) * $t), round($g1 + ($g2 - $g1) * $t), round($b1 + ($b2 - $b1) * $t));
    }

    /** Contraste (WCAG) del texto blanco sobre el color: la barra y los botones llevan texto blanco. */
    public static function contrasteConBlanco(string $hex): float
    {
        $l = collect(sscanf($hex, '#%02x%02x%02x'))->map(function ($c) {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        });
        $lum = 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];

        return 1.05 / ($lum + 0.05);
    }

    public function plantillas()
    {
        return $this->hasMany(Plantilla::class);
    }
}
