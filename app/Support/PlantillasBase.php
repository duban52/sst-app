<?php

namespace App\Support;

use App\Models\Empresa;
use App\Models\Plantilla;

/**
 * Formatos iniciales de cada empresa. Se basan en los formatos de INTERYA S.A.S
 * (FT-SST-034 permiso de alturas, FT-SST-038 ATS, preoperacionales de Google Forms)
 * y cada empresa los puede editar en Configuración > Formatos.
 */
class PlantillasBase
{
    public static function crearPara(Empresa $empresa): void
    {
        foreach (self::todas() as $clave => [$nombre, $codigo, $def]) {
            if (! Plantilla::withoutGlobalScopes()->where(['empresa_id' => $empresa->id, 'clave' => $clave])->exists()) {
                (new Plantilla(compact('clave', 'nombre', 'codigo') + ['version' => 1, 'definicion' => $def]))
                    ->forceFill(['empresa_id' => $empresa->id])->save();
            }
        }
    }

    public static function todas(): array
    {
        return [
            'preop_moto' => ['Inspección preoperacional de moto', 'FT-SST-PRE-01', self::moto()],
            'preop_carro' => ['Inspección preoperacional de carro / camioneta', 'FT-SST-PRE-02', self::carro()],
            'preop_motocarro' => ['Inspección preoperacional de motocarro', 'FT-SST-PRE-03', self::motocarro()],
            'ats' => ['Análisis de trabajo seguro (ATS)', 'FT-SST-038', self::ats()],
            'alturas' => ['Permiso de trabajo seguro en alturas', 'FT-SST-034', self::alturas()],
        ];
    }

    private const BRM = ['opciones' => ['Bueno', 'Regular', 'Malo', 'No aplica'], 'fallas' => ['Malo'], 'alertas' => ['Regular']];

    private const CUMPLE = ['opciones' => ['Cumple', 'No cumple'], 'fallas' => ['No cumple'], 'alertas' => []];

    private const C = ['critico' => true];

    private const SINO = ['Si', 'No'];

    private const SINONA = ['Si', 'No', 'No aplica'];

    public const PELIGROS = [
        '1. Caídas de personal a distinto nivel', '2. Caídas de personal al mismo nivel', '3. Caída de objetos por desplome',
        '4. Caída de objetos por manipulación', '5. Choques o golpes con o contra', '6. Cortes por herramientas u objetos',
        '7. Proyección de partículas', '8. Atrapamiento o aplastamiento', '9. Contacto con energías', '10. Trabajo en caliente',
        '11. Caídas de alturas', '12. Ingreso a espacio confinado', '13. Sobreesfuerzos', '14. Posturas prolongadas o incómodas',
        '15. Manipulación manual de cargas', '16. Movimientos repetitivos', '17. Exposición o contacto con sustancias',
        '18. Exposición a gases, vapores, polvo', '19. Contacto con agentes biológicos',
    ];

    private static function checks(array $items): array
    {
        return array_map(fn ($i) => ['id' => $i[0], 'label' => $i[1], 'tipo' => 'check'] + ($i[2] ?? []), $items);
    }

    private static function fugas(array $items): array
    {
        return array_map(fn ($i) => [
            'id' => $i[0], 'label' => $i[1], 'tipo' => 'select', 'memoria' => true, 'critico' => $i[2] ?? false,
            'opciones' => ['No', 'Si', 'No aplica'], 'fallas' => ['Si'],
        ], $items);
    }

    private static function salud(): array
    {
        return ['titulo' => 'Condición del conductor', 'campos' => [[
            'id' => 'apto_salud', 'tipo' => 'select', 'opciones' => self::SINO, 'fallas' => ['No'], 'critico' => true, 'memoria' => false,
            'label' => '¿Estás en condiciones de salud y descanso para conducir (sin malestar, mareo, fiebre o sueño)?',
        ]]];
    }

    private static function observaciones(): array
    {
        return ['titulo' => 'Observaciones', 'campos' => [
            ['id' => 'observaciones', 'label' => 'Observaciones adicionales', 'tipo' => 'textarea'],
        ]];
    }

    public static function moto(): array
    {
        return ['secciones' => [
            self::salud(),
            ['titulo' => 'Niveles y fugas', 'escala' => self::BRM, 'campos' => [
                ['id' => 'aceite', 'label' => 'Nivel y calidad de aceite', 'tipo' => 'check'],
                ['id' => 'combustible', 'label' => 'Nivel de combustible', 'tipo' => 'select', 'opciones' => ['Alto', 'Medio', 'Bajo'], 'alertas' => ['Bajo']],
                ['id' => 'liquido_frenos', 'label' => 'Nivel de líquido de frenos', 'tipo' => 'select', 'memoria' => true, 'opciones' => ['Alto', 'Medio', 'Bajo', 'No aplica'], 'alertas' => ['Bajo']],
                ...self::fugas([
                    ['fuga_refrigerante', 'Fuga de agua o refrigerante'],
                    ['fuga_combustible', 'Fugas de combustible', true],
                    ['fuga_aceite', 'Fugas de aceite'],
                    ['fuga_frenos', 'Fugas de líquido de frenos', true],
                ]),
            ]],
            ['titulo' => 'Motor, transmisión y frenos', 'escala' => self::BRM, 'campos' => self::checks([
                ['encendido', 'Estado del encendido'],
                ['cadena', 'Estado y tensión de la cadena'],
                ['pinon_corona', 'Estado piñón y corona trasera'],
                ['embrague', 'Estado guaya y sistema de embrague'],
                ['freno_delantero', 'Estado y tensión freno delantero', self::C],
                ['freno_trasero', 'Estado y tensión freno trasero', self::C],
                ['suspension', 'Suspensión (amortiguadores)'],
                ['direccion', 'Funcionamiento de la dirección', self::C],
                ['electrico', 'Sistema eléctrico general'],
                ['caja', 'Funcionamiento caja de cambios'],
                ['exosto', 'Estado del exosto'],
            ])],
            ['titulo' => 'Luces', 'escala' => self::BRM, 'campos' => self::checks([
                ['luces_medias', 'Luces medias'],
                ['luces_altas', 'Luces altas'],
                ['luces_bajas', 'Luces bajas', self::C],
                ['direccionales_del', 'Direccionales delanteras'],
                ['direccionales_tras', 'Direccionales traseras'],
                ['luces_tablero', 'Luces del tablero'],
                ['luz_freno', 'Luz de freno', self::C],
            ])],
            ['titulo' => 'Llantas y estructura', 'escala' => self::BRM, 'campos' => self::checks([
                ['llanta_delantera', 'Llanta delantera', self::C],
                ['llanta_trasera', 'Llanta trasera', self::C],
                ['pernos', 'Pernos de ajuste de llantas'],
                ['silla', 'Estado y ajuste de la silla'],
                ['espejos', 'Espejos'],
                ['manillares', 'Estado de manillares'],
                ['velocimetro', 'Indicador de velocidad'],
                ['pito', 'Pito'],
                ['escalapies', 'Estado de los escalapiés'],
                ['placa_visible', 'Placa'],
            ])],
            ['titulo' => 'Elementos de protección del motociclista', 'escala' => ['opciones' => ['Bueno', 'Regular', 'Malo', 'No tiene'], 'fallas' => ['Malo', 'No tiene'], 'alertas' => ['Regular']], 'campos' => self::checks([
                ['casco', 'Estado del casco', self::C],
                ['rodilleras', 'Protección de rodillas y canillas'],
                ['guantes', 'Guantes'],
            ])],
            self::observaciones(),
        ]];
    }

    public static function carro(): array
    {
        return ['secciones' => [
            self::salud(),
            ['titulo' => 'Condiciones del vehículo', 'escala' => self::CUMPLE, 'campos' => self::checks([
                ['llantas', 'Estado de las llantas', ['critico' => true, 'ayuda' => 'Profundidad del labrado, presión, cortaduras o protuberancias.']],
                ['luces', 'Luces', ['critico' => true, 'ayuda' => 'Altas y bajas, posición, direccionales, freno, reversa y estacionarias.']],
                ['bocina', 'Bocina (pito)'],
                ['liquidos', 'Niveles de líquidos', ['ayuda' => 'Aceite, frenos, limpiaparabrisas, refrigerante y dirección hidráulica.']],
                ['fugas', 'Fugas de fluidos', ['ayuda' => 'Sin fugas ni humedades en el motor ni en el piso donde parqueas.']],
                ['frenos', 'Estado de frenos', ['critico' => true, 'ayuda' => 'Pastillas, tensión del pedal y freno de parqueo.']],
                ['parabrisas', 'Parabrisas', ['ayuda' => 'Sin fisuras; plumillas funcionando.']],
                ['retencion', 'Elementos de retención', ['critico' => true, 'ayuda' => 'Cinturones de seguridad y anclaje de las sillas.']],
                ['tarjeta_propiedad', 'Tarjeta de propiedad en el vehículo', ['ayuda' => 'SOAT y técnico-mecánica los valida el sistema con las fechas registradas.']],
                ['equipo_prevencion', 'Equipo de prevención', ['ayuda' => 'Herramientas, extintor, botiquín, conos, tacos, linterna, repuesto, gato, cruceta y chaleco.']],
                ['testigos', 'Luces de tablero y testigos', ['ayuda' => 'Antes de arrancar, todos los testigos apagados excepto el de parqueo.']],
            ])],
            self::observaciones(),
        ]];
    }

    public static function motocarro(): array
    {
        return ['secciones' => [
            self::salud(),
            ['titulo' => 'Niveles y fugas', 'escala' => self::BRM, 'campos' => [
                ['id' => 'aceite', 'label' => 'Nivel y calidad de aceite', 'tipo' => 'check'],
                ['id' => 'combustible', 'label' => 'Nivel de combustible', 'tipo' => 'select', 'opciones' => ['Alto', 'Medio', 'Bajo'], 'alertas' => ['Bajo']],
                ['id' => 'liquido_frenos', 'label' => 'Nivel de líquido de frenos', 'tipo' => 'select', 'memoria' => true, 'opciones' => ['Alto', 'Medio', 'Bajo', 'No aplica'], 'alertas' => ['Bajo']],
                ...self::fugas([
                    ['fuga_combustible', 'Fugas de combustible', true],
                    ['fuga_aceite', 'Fugas de aceite'],
                    ['fuga_frenos', 'Fugas de líquido de frenos', true],
                ]),
            ]],
            ['titulo' => 'Motor, transmisión, frenos y dirección', 'escala' => self::BRM, 'campos' => self::checks([
                ['encendido', 'Estado del encendido'],
                ['transmision', 'Transmisión (cadena o cardán)'],
                ['embrague', 'Sistema de embrague'],
                ['caja', 'Caja de cambios y reversa'],
                ['freno_delantero', 'Freno delantero', self::C],
                ['freno_trasero', 'Frenos traseros', self::C],
                ['freno_parqueo', 'Freno de parqueo'],
                ['suspension', 'Suspensión'],
                ['direccion', 'Dirección (manubrio o timón)', self::C],
                ['electrico', 'Sistema eléctrico general'],
            ])],
            ['titulo' => 'Luces y señales', 'escala' => self::BRM, 'campos' => self::checks([
                ['luces_altas_bajas', 'Luces altas y bajas', self::C],
                ['direccionales', 'Direccionales'],
                ['luz_freno', 'Luz de freno', self::C],
                ['luz_reversa', 'Luz de reversa'],
                ['pito', 'Pito'],
                ['espejos', 'Espejos'],
            ])],
            ['titulo' => 'Llantas, carrocería y carga', 'escala' => self::BRM, 'campos' => self::checks([
                ['llanta_delantera', 'Llanta delantera', self::C],
                ['llantas_traseras', 'Llantas traseras (2)', self::C],
                ['repuesto', 'Llanta de repuesto y herramienta'],
                ['carroceria', 'Carrocería, cabina y puertas'],
                ['platon', 'Platón o caja de carga'],
                ['sujecion_carga', 'Elementos de sujeción de carga'],
                ['silla_cinturon', 'Silla y cinturón (si aplica)'],
                ['placa_visible', 'Placa'],
            ])],
            ['titulo' => 'Equipo y protección', 'escala' => ['opciones' => ['Bueno', 'Regular', 'Malo', 'No tiene', 'No aplica'], 'fallas' => ['Malo', 'No tiene'], 'alertas' => ['Regular']], 'campos' => self::checks([
                ['casco', 'Casco del conductor (si el motocarro no es cabinado)', self::C],
                ['extintor', 'Extintor'],
                ['botiquin', 'Botiquín'],
                ['conos', 'Conos o señales reflectivas'],
                ['chaleco', 'Chaleco reflectivo'],
            ])],
            self::observaciones(),
        ]];
    }

    public static function ats(): array
    {
        $sn = fn ($id, $label, $extra = []) => ['id' => $id, 'label' => $label, 'tipo' => 'select', 'opciones' => self::SINO, 'requerido' => false] + $extra;

        return ['secciones' => [
            ['titulo' => 'Datos del trabajo', 'campos' => [
                ['id' => 'ciudad', 'label' => 'Ciudad o municipio', 'tipo' => 'text', 'memoria' => true, 'requerido' => true],
                ['id' => 'fecha', 'label' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'hoy' => true],
                ['id' => 'hora_inicio', 'label' => 'Hora de inicio', 'tipo' => 'time', 'requerido' => true, 'ahora' => true],
                ['id' => 'hora_fin', 'label' => 'Hora de finalización', 'tipo' => 'time'],
                ['id' => 'area', 'label' => 'Área o proceso', 'tipo' => 'text', 'memoria' => true],
                ['id' => 'ubicacion', 'label' => 'Ubicación y lugar del trabajo', 'tipo' => 'text', 'requerido' => true],
                ['id' => 'descripcion', 'label' => 'Descripción de la tarea', 'tipo' => 'textarea', 'requerido' => true],
                ['id' => 'permisos', 'label' => 'Para este trabajo se requiere permiso de', 'tipo' => 'multi', 'opciones' => ['Trabajo en alturas', 'Espacio confinado', 'Trabajo en caliente', 'Energías peligrosas', 'Eléctrico', 'Otro']],
            ]],
            ['titulo' => 'Trabajadores ejecutores', 'campos' => [
                ['id' => 'ejecutores', 'label' => 'Trabajadores que ejecutan la tarea', 'tipo' => 'trabajadores', 'rol_firma' => 'Ejecutor'],
            ]],
            ['titulo' => 'Equipos y herramientas', 'campos' => [
                ['id' => 'herr_manuales', 'label' => 'Manuales', 'tipo' => 'textarea', 'memoria' => true],
                ['id' => 'herr_electricas', 'label' => 'Eléctricas', 'tipo' => 'textarea', 'memoria' => true],
                ['id' => 'herr_mecanicas', 'label' => 'Mecánicas', 'tipo' => 'textarea', 'memoria' => true],
                ['id' => 'herr_otras', 'label' => 'Otras', 'tipo' => 'textarea', 'memoria' => true],
            ]],
            ['titulo' => 'Análisis de la tarea en alturas', 'ayuda' => 'Deje en blanco si la tarea no es en alturas.', 'campos' => [
                ['id' => 'altura_desde', 'label' => 'Altura desde (m)', 'tipo' => 'number'],
                ['id' => 'altura_hasta', 'label' => 'Altura hasta (m)', 'tipo' => 'number'],
                $sn('anclajes', '¿Se han establecido los puntos de anclaje?', ['fallas' => ['No']]),
                ['id' => 'sistema_acceso', 'label' => '¿Cuál es el sistema de acceso al lugar de trabajo?', 'tipo' => 'text', 'memoria' => true],
                $sn('calculo_caida', '¿Se han realizado los cálculos de la distancia de caída?', ['fallas' => ['No']]),
                $sn('hoyos_alturas', '¿Existen hoyos o grietas debajo del área de trabajo?', ['alertas' => ['Si']]),
                ['id' => 'prevencion_alturas', 'label' => 'Sistemas de prevención y protección requeridos', 'tipo' => 'textarea', 'memoria' => true],
                ['id' => 'materiales_alturas', 'label' => 'Materiales y recursos a utilizar', 'tipo' => 'textarea', 'memoria' => true],
                $sn('resbalar_alturas', '¿Hay peligro de resbalar o tropezar alrededor del área?', ['alertas' => ['Si']]),
                ['id' => 'num_trabajadores', 'label' => '¿Cuántos trabajadores se requieren?', 'tipo' => 'number'],
                $sn('distancias', '¿Se cumplen las distancias de seguridad?', ['fallas' => ['No']]),
                ['id' => 'distancia_m', 'label' => 'Distancia de seguridad (m)', 'tipo' => 'text'],
                ['id' => 'otros_peligros_alturas', 'label' => 'Otros peligros en el lugar (chispas, electricidad, químicos, superficies, cargas…)', 'tipo' => 'textarea'],
            ]],
            ['titulo' => 'Análisis de la tarea en piso', 'campos' => [
                ['id' => 'peligros_piso', 'label' => '¿Qué tipo de peligros identifica en el área?', 'tipo' => 'textarea'],
                ['id' => 'prevencion_piso', 'label' => 'Sistemas de prevención y protección requeridos', 'tipo' => 'textarea', 'memoria' => true],
                ['id' => 'num_trabajadores_piso', 'label' => '¿Cuántos trabajadores se requieren?', 'tipo' => 'number'],
                ['id' => 'materiales_piso', 'label' => 'Materiales y recursos a utilizar', 'tipo' => 'textarea', 'memoria' => true],
                $sn('hoyos_piso', '¿Existen hoyos o grietas en el área de trabajo?', ['alertas' => ['Si']]),
                $sn('resbalar_piso', '¿Hay peligro de resbalar o tropezar alrededor del área?', ['alertas' => ['Si']]),
                $sn('distancias_piso', '¿Se cumplen las distancias de seguridad?', ['fallas' => ['No']]),
                ['id' => 'otros_peligros_piso', 'label' => 'Otros peligros en el lugar', 'tipo' => 'textarea'],
            ]],
            ['titulo' => 'Elementos de protección requeridos', 'campos' => [
                ['id' => 'epp', 'label' => 'Elementos de protección', 'tipo' => 'multi', 'opciones' => ['Arnés dieléctrico', 'Casco dieléctrico', 'Gafas de seguridad', 'Botas dieléctricas', 'Guantes de nitrilo', 'Eslinga de posicionamiento', 'Tie off', 'Línea de vida']],
                ['id' => 'epp_otros', 'label' => 'Otros elementos', 'tipo' => 'text', 'memoria' => true],
            ]],
            ['titulo' => 'Peligros y paso a paso', 'ayuda' => 'En cada paso escriba los números del catálogo de peligros.', 'campos' => [
                ['id' => 'peligros', 'label' => 'Peligros identificados', 'tipo' => 'multi', 'opciones' => self::PELIGROS],
                ['id' => 'pasos', 'label' => 'Descripción del trabajo paso a paso', 'tipo' => 'pasos', 'requerido' => true],
            ]],
            ['titulo' => 'Evaluación del riesgo', 'campos' => [
                ['id' => 'posible_incidente', 'label' => '¿Es posible, probable o casi seguro que ocurra un incidente?', 'tipo' => 'select', 'opciones' => self::SINO, 'alertas' => ['Si'], 'memoria' => false,
                    'ayuda' => 'Si responde Sí, deténgase, analice el paso a paso con el supervisor y revise los controles.'],
                ['id' => 'seguro_proceder', 'label' => '¿Es seguro proceder con los controles adicionales?', 'tipo' => 'select', 'opciones' => self::SINO, 'fallas' => ['No'], 'critico' => true, 'memoria' => false,
                    'ayuda' => 'Si responde No, consulte al supervisor antes de tomar cualquier decisión.'],
            ]],
            ['titulo' => 'Emisor', 'campos' => [
                ['id' => 'emisor', 'label' => 'Trabajador emisor del ATS', 'tipo' => 'persona', 'rol_firma' => 'Emisor', 'requerido' => true],
            ]],
        ]];
    }

    public static function alturas(): array
    {
        $sinona = fn ($id, $label, $extra = []) => ['id' => $id, 'label' => $label, 'tipo' => 'select', 'opciones' => self::SINONA, 'memoria' => true] + $extra;
        $sino = fn ($id, $label, $falla, $extra = []) => ['id' => $id, 'label' => $label, 'tipo' => 'select', 'opciones' => self::SINO, 'fallas' => [$falla], 'critico' => true] + $extra;

        return ['secciones' => [
            ['titulo' => 'Vigencia del permiso', 'campos' => [
                ['id' => 'fecha', 'label' => 'Fecha de expedición', 'tipo' => 'date', 'requerido' => true, 'hoy' => true],
                ['id' => 'fecha_fin', 'label' => 'Fecha de terminación', 'tipo' => 'date', 'requerido' => true, 'hoy' => true],
                ['id' => 'hora_inicio', 'label' => 'Hora de inicio de la tarea', 'tipo' => 'time', 'requerido' => true, 'ahora' => true],
                ['id' => 'hora_fin', 'label' => 'Hora de terminación de la tarea', 'tipo' => 'time'],
                ['id' => 'ubicacion', 'label' => 'Ubicación del trabajo', 'tipo' => 'text', 'requerido' => true],
            ]],
            ['titulo' => 'Trabajadores autorizados', 'ayuda' => 'Solo se pueden elegir trabajadores con concepto médico apto, certificado de alturas vigente y ARL.', 'campos' => [
                ['id' => 'trabajadores', 'label' => 'Trabajadores autorizados', 'tipo' => 'trabajadores', 'rol_firma' => 'Trabajador autorizado', 'alturas' => true],
            ]],
            ['titulo' => 'Tipo de trabajo', 'campos' => [
                ['id' => 'tipo_trabajo', 'label' => 'Tipo de trabajo en alturas a realizar', 'tipo' => 'text', 'memoria' => true, 'requerido' => true],
                ['id' => 'altura', 'label' => 'Altura aproximada del trabajo', 'tipo' => 'select', 'opciones' => ['De 2 a 4 m', 'De 4 a 10 m', 'De 10 a 20 m', 'Más de 20 m'], 'memoria' => true],
                $sino('seguridad_social', '¿Se verificó que la seguridad social de los trabajadores está vigente?', 'No'),
            ]],
            ['titulo' => 'Aptitud de los trabajadores', 'campos' => [
                $sino('examen_alturas', '¿Cuentan con examen médico ocupacional con énfasis en alturas?', 'No'),
                $sino('aptitud_psicofisica', '¿El examen médico certifica la aptitud psicofísica?', 'No'),
                $sino('condicion_salud', '¿Algún trabajador presenta hoy una condición de salud que le impida trabajar en alturas?', 'Si', ['memoria' => false]),
                $sino('medicamentos', '¿Algún trabajador toma medicamentos que causen sueño, vértigo o mareo?', 'Si', ['memoria' => false]),
                $sino('certificacion', '¿Cuentan con certificación de capacitación o competencia vigente en alturas?', 'No'),
                ['id' => 'aptitud_otros', 'label' => 'Otros', 'tipo' => 'text'],
            ]],
            ['titulo' => 'Descripción y procedimiento', 'campos' => [
                ['id' => 'procedimiento', 'label' => 'Descripción y procedimiento de la tarea', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => true],
            ]],
            ['titulo' => 'Medidas de prevención colectivas contra caídas', 'campos' => [
                $sinona('delimitacion', 'Delimitación del área'),
                $sinona('linea_advertencia', 'Línea de advertencia'),
                $sinona('desniveles', 'Manejo de desniveles'),
                $sinona('barandas', 'Barandas'),
                $sinona('control_acceso', 'Control de acceso'),
                $sinona('ayudante', 'Ayudante de seguridad'),
                $sinona('huecos', 'Control en superficies con huecos o aberturas'),
            ]],
            ['titulo' => 'Sistemas de acceso', 'campos' => [
                ['id' => 'escaleras', 'label' => 'Escaleras', 'tipo' => 'multi', 'opciones' => ['Escalera de extensión', 'Escalera de tijera', 'Escalera sencilla', 'Escalera fija']],
                ['id' => 'andamios', 'label' => 'Andamios', 'tipo' => 'multi', 'opciones' => ['Andamio multidireccional', 'Andamio de sistema o tubular', 'Andamio colgante', 'Andamio suspendido']],
                $sinona('andamio_ruedas', 'La base del andamio se encuentra sobre ruedas'),
                $sinona('andamio_escaleras', 'La configuración del andamio cuenta con escaleras'),
                ['id' => 'acceso_otro', 'label' => 'Otro sistema de acceso', 'tipo' => 'text', 'memoria' => true],
                $sinona('autoestables', '¿Los sistemas de acceso son autoestables y autosoportables?', ['fallas' => ['No']]),
            ]],
            ['titulo' => 'Medidas de protección contra caídas', 'campos' => [
                $sinona('anclaje_por_trabajador', '¿Se cuenta con puntos de anclaje para cada trabajador?', ['fallas' => ['No'], 'critico' => true]),
                $sinona('anclajes_certificados', '¿Los puntos de anclaje se encuentran certificados?', ['fallas' => ['No']]),
                ['id' => 'equipos_caidas', 'label' => 'Sistemas de protección contra caídas y puntos de anclaje', 'tipo' => 'multi', 'opciones' => [
                    'Arnés dieléctrico', 'Eslinga de posicionamiento', 'Eslinga con absorbedor', 'Conector de anclaje (tie off)', 'Mosquetones',
                    'Anclaje sobre torre', 'Cuerdas elásticas', 'Descendedor', 'Anclaje sobre poste', 'Línea de vida portátil (H)',
                    'Línea de vida fija horizontal', 'Línea de vida fija vertical', 'Línea de vida autorretráctil', 'Línea de vida portátil (V)',
                    'Frenos', 'Sistema de poleas',
                ]],
                ['id' => 'equipos_caidas_otro', 'label' => 'Otro equipo', 'tipo' => 'text', 'memoria' => true],
            ]],
            ['titulo' => 'EPP, herramientas y equipos', 'campos' => [
                ['id' => 'epp', 'label' => 'Elementos de protección personal', 'tipo' => 'multi', 'opciones' => ['Casco', 'Barbuquejo', 'Guante de nailon con capa de nitrilo', 'Botas de seguridad dieléctricas']],
                ['id' => 'epp_otros', 'label' => 'Otros EPP', 'tipo' => 'text', 'memoria' => true],
                ['id' => 'herramientas', 'label' => 'Herramientas y equipos a utilizar', 'tipo' => 'multi', 'opciones' => [
                    'Destornillador de pala', 'Destornillador de estrella', 'Alicate', 'Cortadora de fibra', 'Taladro', 'Martillo',
                    'Power meter', 'Cortafrío', 'VFL', 'OTDR', 'Pesca o sonda', 'Pelacable de fibra / RG-6', 'Ponchadora RJ-45 / RG-6',
                ]],
                ['id' => 'herramientas_otras', 'label' => 'Otras herramientas', 'tipo' => 'text', 'memoria' => true],
                ['id' => 'observaciones', 'label' => 'Observaciones', 'tipo' => 'textarea'],
            ]],
            ['titulo' => 'Responsables', 'campos' => [
                ['id' => 'autoriza', 'label' => 'Persona que autoriza el trabajo', 'tipo' => 'persona', 'requerido' => true],
                ['id' => 'resp_emergencias', 'label' => 'Responsable de activar el plan de emergencias', 'tipo' => 'persona', 'requerido' => true],
                ['id' => 'coordinador', 'label' => 'Coordinador de trabajo en alturas', 'tipo' => 'persona', 'requerido' => true],
                ['id' => 'ayudante_seguridad', 'label' => 'Ayudante de seguridad (cuando aplique)', 'tipo' => 'persona'],
            ]],
        ]];
    }
}
