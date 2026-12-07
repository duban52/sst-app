<?php

namespace App\Support;

/**
 * Estándares mínimos del SG-SST, Resolución 0312 de 2019.
 * ITEMS: tabla de valores del artículo 27 (60 ítems, suman 100).
 * SIETE y VEINTIUNO: equivalencia de los artículos 3 y 9 con los ítems de la tabla. La norma no les asigna
 * pesos propios; se califican con los valores del artículo 27 y el resultado se expresa sobre el total aplicable.
 */
class Estandares0312
{
    public const CICLOS = ['P' => 'Planear', 'H' => 'Hacer', 'V' => 'Verificar', 'A' => 'Actuar'];

    /** código => [ciclo, estándar, ítem, valor] */
    public const ITEMS = [
        '1.1.1' => ['P', 'Recursos', 'Responsable del Sistema de Gestión de Seguridad y Salud en el Trabajo SG-SST', 0.5],
        '1.1.2' => ['P', 'Recursos', 'Responsabilidades en el Sistema de Gestión de Seguridad y Salud en el Trabajo – SG-SST', 0.5],
        '1.1.3' => ['P', 'Recursos', 'Asignación de recursos para el Sistema de Gestión de Seguridad y Salud en el Trabajo – SG-SST', 0.5],
        '1.1.4' => ['P', 'Recursos', 'Afiliación al Sistema General de Riesgos Laborales', 0.5],
        '1.1.5' => ['P', 'Recursos', 'Identificación de trabajadores de alto riesgo y cotización de pensión especial', 0.5],
        '1.1.6' => ['P', 'Recursos', 'Conformación COPASST', 0.5],
        '1.1.7' => ['P', 'Recursos', 'Capacitación COPASST', 0.5],
        '1.1.8' => ['P', 'Recursos', 'Conformación Comité Convivencia', 0.5],
        '1.2.1' => ['P', 'Capacitación en el SG-SST', 'Programa Capacitación promoción y prevención – PyP', 2],
        '1.2.2' => ['P', 'Capacitación en el SG-SST', 'Inducción y Reinducción en Sistema de Gestión de Seguridad y Salud en el Trabajo SG-SST, actividades de Promoción y Prevención PyP', 2],
        '1.2.3' => ['P', 'Capacitación en el SG-SST', 'Responsables del Sistema de Gestión de Seguridad y Salud en el Trabajo SG-SST con curso virtual de 50 horas', 2],
        '2.1.1' => ['P', 'Política de SST', 'Política del SG-SST firmada, fechada y comunicada al COPASST', 1],
        '2.2.1' => ['P', 'Objetivos del SG-SST', 'Objetivos definidos, claros, medibles, cuantificables, con metas, documentados, revisados del SG-SST', 1],
        '2.3.1' => ['P', 'Evaluación inicial del SG-SST', 'Evaluación e identificación de prioridades', 1],
        '2.4.1' => ['P', 'Plan anual de trabajo', 'Plan que identifica objetivos, metas, responsabilidad, recursos con cronograma y firmado', 2],
        '2.5.1' => ['P', 'Conservación de la documentación', 'Archivo o retención documental del SG-SST', 2],
        '2.6.1' => ['P', 'Rendición de cuentas', 'Rendición sobre el desempeño', 1],
        '2.7.1' => ['P', 'Normatividad nacional vigente y aplicable', 'Matriz legal', 2],
        '2.8.1' => ['P', 'Comunicación', 'Mecanismos de comunicación, auto reporte en SG-SST', 1],
        '2.9.1' => ['P', 'Adquisiciones', 'Identificación, evaluación, para adquisición de productos y servicios en SG-SST', 1],
        '2.10.1' => ['P', 'Contratación', 'Evaluación y selección de proveedores y contratistas', 2],
        '2.11.1' => ['P', 'Gestión del cambio', 'Evaluación del impacto de cambios internos y externos en el SG-SST', 1],
        '3.1.1' => ['H', 'Condiciones de salud en el trabajo', 'Descripción sociodemográfica – Diagnóstico de condiciones de salud', 1],
        '3.1.2' => ['H', 'Condiciones de salud en el trabajo', 'Actividades de Promoción y Prevención en Salud', 1],
        '3.1.3' => ['H', 'Condiciones de salud en el trabajo', 'Información al médico de los perfiles de cargo', 1],
        '3.1.4' => ['H', 'Condiciones de salud en el trabajo', 'Realización de Evaluaciones Médicas Ocupacionales - Peligros - Periodicidad - Comunicación al Trabajador', 1],
        '3.1.5' => ['H', 'Condiciones de salud en el trabajo', 'Custodia de Historias Clínicas', 1],
        '3.1.6' => ['H', 'Condiciones de salud en el trabajo', 'Restricciones y recomendaciones médico/laborales', 1],
        '3.1.7' => ['H', 'Condiciones de salud en el trabajo', 'Estilos de vida y entornos saludables (controles tabaquismo, alcoholismo, farmacodependencia y otros)', 1],
        '3.1.8' => ['H', 'Condiciones de salud en el trabajo', 'Agua potable, servicios sanitarios y disposición de basuras', 1],
        '3.1.9' => ['H', 'Condiciones de salud en el trabajo', 'Eliminación adecuada de residuos sólidos, líquidos o gaseosos', 1],
        '3.2.1' => ['H', 'Registro, reporte e investigación de accidentes y enfermedades laborales', 'Reporte de los Accidentes de Trabajo y Enfermedad Laboral a la ARL, EPS y Dirección Territorial del Ministerio de Trabajo', 2],
        '3.2.2' => ['H', 'Registro, reporte e investigación de accidentes y enfermedades laborales', 'Investigación de incidentes, accidentes y enfermedades laborales', 2],
        '3.2.3' => ['H', 'Registro, reporte e investigación de accidentes y enfermedades laborales', 'Registro y análisis estadístico de accidentes y enfermedades laborales', 1],
        '3.3.1' => ['H', 'Vigilancia de las condiciones de salud', 'Medición de la frecuencia de la accidentalidad', 1],
        '3.3.2' => ['H', 'Vigilancia de las condiciones de salud', 'Medición de la severidad de la accidentalidad', 1],
        '3.3.3' => ['H', 'Vigilancia de las condiciones de salud', 'Medición de la mortalidad por Accidentes de Trabajo', 1],
        '3.3.4' => ['H', 'Vigilancia de las condiciones de salud', 'Medición de la prevalencia de Enfermedad Laboral', 1],
        '3.3.5' => ['H', 'Vigilancia de las condiciones de salud', 'Medición de la incidencia de Enfermedad Laboral', 1],
        '3.3.6' => ['H', 'Vigilancia de las condiciones de salud', 'Medición del ausentismo por causa médica', 1],
        '4.1.1' => ['H', 'Identificación de peligros y valoración de riesgos', 'Metodología para la identificación de peligros, evaluación y valoración de los riesgos', 4],
        '4.1.2' => ['H', 'Identificación de peligros y valoración de riesgos', 'Identificación de peligros con participación de todos los niveles de la empresa', 4],
        '4.1.3' => ['H', 'Identificación de peligros y valoración de riesgos', 'Identificación de sustancias catalogadas como carcinógenas o con toxicidad aguda', 3],
        '4.1.4' => ['H', 'Identificación de peligros y valoración de riesgos', 'Realización mediciones ambientales, químicos, físicos y biológicos', 4],
        '4.2.1' => ['H', 'Medidas de prevención y control', 'Implementación de medidas de prevención y control de peligros/riesgos identificados', 2.5],
        '4.2.2' => ['H', 'Medidas de prevención y control', 'Verificación de aplicación de medidas de prevención y control por parte de los trabajadores', 2.5],
        '4.2.3' => ['H', 'Medidas de prevención y control', 'Elaboración de procedimientos, instructivos, fichas, protocolos', 2.5],
        '4.2.4' => ['H', 'Medidas de prevención y control', 'Realización de inspecciones sistemáticas a las instalaciones, maquinaria o equipos con la participación del COPASST', 2.5],
        '4.2.5' => ['H', 'Medidas de prevención y control', 'Mantenimiento periódico de instalaciones, equipos, máquinas, herramientas', 2.5],
        '4.2.6' => ['H', 'Medidas de prevención y control', 'Entrega de Elementos de Protección Personal EPP, se verifica con contratistas y subcontratistas', 2.5],
        '5.1.1' => ['H', 'Plan de prevención, preparación y respuesta ante emergencias', 'Se cuenta con el Plan de Prevención, Preparación y Respuesta ante emergencias', 5],
        '5.1.2' => ['H', 'Plan de prevención, preparación y respuesta ante emergencias', 'Brigada de prevención conformada, capacitada y dotada', 5],
        '6.1.1' => ['V', 'Gestión y resultados del SG-SST', 'Definición de indicadores del SG-SST de acuerdo condiciones de la empresa', 1.25],
        '6.1.2' => ['V', 'Gestión y resultados del SG-SST', 'La empresa adelanta auditoría por lo menos una vez al año', 1.25],
        '6.1.3' => ['V', 'Gestión y resultados del SG-SST', 'Revisión anual por la alta dirección, resultados y alcance de la auditoría', 1.25],
        '6.1.4' => ['V', 'Gestión y resultados del SG-SST', 'Planificación auditorías con el COPASST', 1.25],
        '7.1.1' => ['A', 'Acciones preventivas y correctivas', 'Definición de acciones preventivas y correctivas con base en resultados del SG-SST', 2.5],
        '7.1.2' => ['A', 'Acciones preventivas y correctivas', 'Acciones de mejora conforme a revisión de la alta dirección', 2.5],
        '7.1.3' => ['A', 'Acciones preventivas y correctivas', 'Acciones de mejora con base en investigaciones de accidentes de trabajo y enfermedades laborales', 2.5],
        '7.1.4' => ['A', 'Acciones preventivas y correctivas', 'Elaboración Plan de Mejoramiento e implementación de medidas y acciones correctivas solicitadas por autoridades y ARL', 2.5],
    ];

    /** Art. 3: empresas de 10 o menos trabajadores, riesgo I a III. */
    public const SIETE = ['1.1.1', '1.1.4', '1.2.1', '2.4.1', '3.1.4', '4.1.2', '4.2.1'];

    /** Art. 9: empresas de 11 a 50 trabajadores, riesgo I a III. */
    public const VEINTIUNO = ['1.1.1', '1.1.3', '1.1.4', '1.1.6', '1.1.8', '1.2.1', '2.1.1', '2.4.1', '2.5.1', '3.1.1', '3.1.2',
        '3.1.4', '3.1.6', '3.2.1', '3.2.2', '4.1.2', '4.2.5', '4.2.6', '5.1.1', '5.1.2', '6.1.3'];

    /** @return array<string, array> los ítems que debe evaluar una empresa con 7, 21 o 60 estándares */
    public static function aplicables(int $estandares): array
    {
        return match ($estandares) {
            7 => array_intersect_key(self::ITEMS, array_flip(self::SIETE)),
            21 => array_intersect_key(self::ITEMS, array_flip(self::VEINTIUNO)),
            default => self::ITEMS,
        };
    }

    /** Puntaje 0-100: "cumple" y "no aplica" (justificado) suman el valor del ítem (art. 27). */
    public static function puntaje(int $estandares, array $calificaciones): float
    {
        $items = self::aplicables($estandares);
        $total = array_sum(array_column($items, 3));
        $logrado = 0;
        foreach ($items as $codigo => $i) {
            if (in_array($calificaciones[$codigo] ?? null, ['cumple', 'no_aplica'], true)) {
                $logrado += $i[3];
            }
        }

        return $total ? round(100 * $logrado / $total, 2) : 0;
    }

    /** Art. 28. */
    public static function valoracion(float $puntaje): array
    {
        return match (true) {
            $puntaje < 60 => ['Crítico', 'red', 'Plan de mejoramiento inmediato a disposición del Ministerio del Trabajo; reporte de avances a la ARL en máximo tres meses; seguimiento anual y plan de visita del Ministerio.'],
            $puntaje <= 85 => ['Moderadamente aceptable', 'amber', 'Plan de mejoramiento a disposición del Ministerio del Trabajo; reporte de avances a la ARL en máximo seis meses; plan de visita del Ministerio.'],
            default => ['Aceptable', 'green', 'Mantener la calificación y la evidencia a disposición del Ministerio del Trabajo, e incluir las mejoras en el plan anual de trabajo.'],
        };
    }
}
