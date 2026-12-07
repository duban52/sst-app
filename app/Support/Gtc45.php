<?php

namespace App\Support;

/** Valoración de riesgos según la GTC 45 (2012): NP = ND × NE, NR = NP × NC. */
class Gtc45
{
    public const CLASIFICACION = ['Biológico', 'Físico', 'Químico', 'Psicosocial', 'Biomecánico', 'Condiciones de seguridad', 'Fenómenos naturales'];

    public const ND = [10 => 'Muy alto (10)', 6 => 'Alto (6)', 2 => 'Medio (2)', 0 => 'Bajo (sin valor)'];

    public const NE = [4 => 'Continua (4)', 3 => 'Frecuente (3)', 2 => 'Ocasional (2)', 1 => 'Esporádica (1)'];

    public const NC = [100 => 'Mortal o catastrófico (100)', 60 => 'Muy grave (60)', 25 => 'Grave (25)', 10 => 'Leve (10)'];

    public static function np(int $nd, int $ne): int
    {
        return $nd * $ne;
    }

    public static function interpretacionNp(int $np): string
    {
        return match (true) {
            $np >= 24 => 'Muy alto',
            $np >= 10 => 'Alto',
            $np >= 6 => 'Medio',
            default => 'Bajo',
        };
    }

    /** @return array{0: string, 1: string, 2: string} nivel (I-IV), aceptabilidad, significado */
    public static function nivelRiesgo(int $nr): array
    {
        return match (true) {
            $nr >= 600 => ['I', 'No aceptable', 'Situación crítica. Suspender actividades hasta que el riesgo esté bajo control. Intervención urgente.'],
            $nr >= 150 => ['II', 'No aceptable o aceptable con control específico', 'Corregir y adoptar medidas de control de inmediato.'],
            $nr >= 40 => ['III', 'Mejorable', 'Mejorar si es posible. Justificar la intervención y su rentabilidad.'],
            default => ['IV', 'Aceptable', 'Mantener las medidas de control existentes; comprobaciones periódicas.'],
        };
    }
}
