<?php

namespace App\Support;

use App\Models\Empresa;
use App\Models\RequisitoLegal;

/**
 * Normas de SST que aplican a casi toda empresa en Colombia; cada empresa la ajusta a su actividad.
 * Revisada a diciembre de 2026: la Res. 1843 de 2025 derogó la Res. 2346 de 2007 (evaluaciones médicas) y la Res. 3461 de 2025 derogó la 652 de 2012 (convivencia).
 */
class MatrizLegalBase
{
    /** [tipo, número, año, emisor, título, tema, artículos, obligación] */
    public const NORMAS = [
        ['Ley', '9', 1979, 'Congreso de la República', 'Código Sanitario Nacional', 'Disposiciones generales de salud ocupacional', 'Título III', 'Preservar y mejorar la salud de los trabajadores; programa de salud ocupacional en cada lugar de trabajo.'],
        ['Resolución', '2400', 1979, 'Ministerio de Trabajo', 'Estatuto de seguridad industrial', 'Higiene y seguridad en los establecimientos de trabajo', 'Arts. 2, 3, 176 a 201', 'Condiciones de instalaciones, servicios sanitarios y suministro de elementos de protección personal.'],
        ['Resolución', '2013', 1986, 'Ministerios de Trabajo y Salud', 'Comités de medicina, higiene y seguridad industrial', 'COPASST', 'Todo', 'Conformar el comité paritario (o vigía en menos de 10 trabajadores), con reuniones mensuales y actas.'],
        ['Decreto Ley', '1295', 1994, 'Ministerio de Trabajo', 'Sistema General de Riesgos Profesionales', 'Afiliación y cotización a riesgos laborales', 'Arts. 4, 13, 21, 22', 'Afiliar a todos los trabajadores a una ARL, pagar cotizaciones y facilitar la capacitación.'],
        ['Ley', '1010', 2006, 'Congreso de la República', 'Acoso laboral', 'Convivencia laboral', 'Arts. 9 y 10', 'Prevenir el acoso laboral y tener un procedimiento interno, confidencial y conciliatorio.'],
        ['Resolución', '1401', 2007, 'Ministerio de la Protección Social', 'Investigación de incidentes y accidentes de trabajo', 'Investigación de accidentes', 'Todo', 'Investigar todos los incidentes y accidentes dentro de los 15 días siguientes, con el equipo investigador definido.'],
        ['Resolución', '2646', 2008, 'Ministerio de la Protección Social', 'Factores de riesgo psicosocial', 'Riesgo psicosocial', 'Arts. 5 a 18', 'Identificar, evaluar e intervenir los factores de riesgo psicosocial.'],
        ['Resolución', '3461', 2025, 'Ministerio del Trabajo', 'Comité de convivencia laboral', 'Convivencia laboral', 'Todo (deroga las Res. 652 y 1356 de 2012)', 'Conformar el comité de convivencia (paritario, período de 2 años), reunirlo cada mes, tramitar las quejas en los plazos fijados y presentar informes trimestrales y anual.'],
        ['Ley', '1562', 2012, 'Congreso de la República', 'Sistema de Riesgos Laborales', 'Riesgos laborales', 'Arts. 1, 2, 30', 'Implementar el SG-SST; afiliación de contratistas; reporte de accidentes.'],
        ['Ley', '1581', 2012, 'Congreso de la República', 'Protección de datos personales', 'Datos personales y de salud', 'Arts. 5, 6, 17', 'Tratar los datos sensibles de salud con autorización, confidencialidad y seguridad.'],
        ['Decreto', '1072', 2015, 'Ministerio del Trabajo', 'Decreto Único Reglamentario del Sector Trabajo', 'Sistema de gestión de SST', 'Libro 2, Parte 2, Título 4, Capítulo 6', 'Diseñar, implementar, evaluar y mejorar el SG-SST con el ciclo PHVA; conservar los registros 20 años.'],
        ['Decreto', '472', 2015, 'Ministerio del Trabajo', 'Multas por infracciones a las normas de SST', 'Sanciones', 'Todo', 'Criterios de graduación de multas y cierre de lugares de trabajo por incumplimiento.'],
        ['Resolución', '0312', 2019, 'Ministerio del Trabajo', 'Estándares mínimos del SG-SST', 'Estándares mínimos', 'Arts. 3, 9, 16, 27, 28, 30', 'Autoevaluación anual de estándares mínimos, plan de mejoramiento e indicadores.'],
        ['Resolución', '4272', 2021, 'Ministerio del Trabajo', 'Trabajo seguro en alturas', 'Trabajo en alturas', 'Todo', 'Programa de protección contra caídas, permisos de trabajo, certificación y equipos inspeccionados.'],
        ['Resolución', '2764', 2022, 'Ministerio del Trabajo', 'Batería de instrumentos para evaluar factores de riesgo psicosocial', 'Riesgo psicosocial', 'Todo', 'Aplicar la batería de riesgo psicosocial con la periodicidad que define el nivel de riesgo.'],
        ['Ley', '2365', 2024, 'Congreso de la República', 'Acoso sexual en el ámbito laboral', 'Convivencia laboral', 'Todo', 'Prevenir, atender y sancionar el acoso sexual laboral: política y protocolo con ruta de atención, recibir quejas por cualquier medio y proteger la estabilidad de la víctima.'],
        ['Ley', '1355', 2009, 'Congreso de la República', 'Obesidad y enfermedades crónicas no transmisibles', 'Pausas activas y hábitos saludables', 'Art. 5', 'Promover la actividad física y las pausas activas durante la jornada laboral, con apoyo de la ARL.'],
        ['Ley', '1523', 2012, 'Congreso de la República', 'Política nacional de gestión del riesgo de desastres', 'Emergencias', 'Arts. 2 y 42', 'Analizar los riesgos de desastre que la actividad pueda generar o que puedan afectarla, y adoptar medidas de reducción y planes de emergencia y contingencia.'],
        ['Ley', '1575', 2012, 'Congreso de la República', 'Ley general de bomberos de Colombia', 'Emergencias', 'Todo', 'Cumplir las condiciones de seguridad humana y protección contra incendio de las instalaciones y atender las inspecciones de los bomberos.'],
        ['Decreto', '2157', 2017, 'Presidencia de la República', 'Plan de gestión del riesgo de desastres de entidades públicas y privadas (PGRDEPP)', 'Emergencias', 'Todo', 'Formular el plan de gestión del riesgo: conocimiento y reducción del riesgo y manejo del desastre, con plan de emergencia y contingencia.'],
        ['Decreto', '1072', 2015, 'Ministerio del Trabajo', 'Prevención, preparación y respuesta ante emergencias', 'Emergencias', 'Art. 2.2.4.6.25', 'Plan de emergencias con análisis de amenazas y vulnerabilidad, brigada capacitada y dotada, procedimientos de evacuación y simulacros como mínimo una vez al año.'],
        ['Norma técnica', 'NTC 1461', 1987, 'ICONTEC', 'Higiene y seguridad. Colores y señales de seguridad', 'Señalización y código de colores', 'Todo', 'Señalizar con los colores y formas de seguridad: rojo (prohibición y equipos contra incendio), amarillo (advertencia), azul (obligación) y verde (salvamento, evacuación y primeros auxilios).'],
        ['Ley', '1503', 2011, 'Congreso de la República', 'Seguridad vial', 'Plan estratégico de seguridad vial', 'Art. 12 (modificado por Ley 2050 de 2020)', 'Diseñar e implementar el PESV si la empresa tiene la flota o conductores que la norma exige.'],
        ['Resolución', '20223040040595', 2022, 'Ministerio de Transporte', 'Metodología del Plan Estratégico de Seguridad Vial', 'Plan estratégico de seguridad vial', 'Todo (compilada en Res. 20223040045295 de 2022)', 'Diseñar, implementar y verificar el PESV según el nivel de la empresa; inspecciones preoperacionales.'],
        ['Resolución', '1843', 2025, 'Ministerio del Trabajo', 'Evaluaciones médicas ocupacionales', 'Evaluaciones médicas', 'Todo (deroga la Res. 2346 de 2007)', 'Practicar evaluaciones de preingreso, periódicas, egreso, post-incapacidad, retorno laboral y seguimiento; custodia de historias clínicas.'],
        ['Decreto', '1347', 2021, 'Ministerio del Trabajo', 'Programa de prevención de accidentes mayores', 'Accidentes mayores', 'Todo', 'Aplica si la empresa maneja sustancias peligrosas en las cantidades umbral.'],
    ];

    /** Normas agregadas después: se suman a las matrices que ya existen sin tocar lo que la empresa cambió. */
    public static function completar(Empresa $empresa): void
    {
        foreach (self::NORMAS as [$tipo, $numero, $anio, $emisor, $titulo, $tema, $articulos, $obligacion]) {
            $q = RequisitoLegal::withoutGlobalScopes()->where('empresa_id', $empresa->id)->where('numero', $numero)->where('anio', $anio)->where('titulo', $titulo);
            if (! $q->exists()) {
                (new RequisitoLegal(compact('tipo', 'numero', 'anio', 'emisor', 'titulo', 'tema', 'articulos', 'obligacion')))->forceFill(['empresa_id' => $empresa->id])->save();
            }
        }
    }

    public static function crearPara(Empresa $empresa): void
    {
        if (RequisitoLegal::withoutGlobalScopes()->where('empresa_id', $empresa->id)->exists()) {
            return;
        }
        foreach (self::NORMAS as [$tipo, $numero, $anio, $emisor, $titulo, $tema, $articulos, $obligacion]) {
            (new RequisitoLegal(compact('tipo', 'numero', 'anio', 'emisor', 'titulo', 'tema', 'articulos', 'obligacion')))
                ->forceFill(['empresa_id' => $empresa->id])->save();
        }
    }
}
