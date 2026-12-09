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
            'permiso' => ['Solicitud de permiso', 'FT-SST-057', self::permiso()],
            'epp' => ['Entrega de elementos de protección personal', 'FT-SST-EPP-01', self::epp()],
            'capacitacion' => ['Registro de capacitación y asistencia', 'FT-SST-CAP-01', self::capacitacion()],
            'acta_comite' => ['Acta de reunión de comité', 'FT-SST-ACT-01', self::actaComite()],
            'simulacro' => ['Registro y evaluación de simulacro', 'FT-SST-SIM-01', self::simulacro()],
            'revision_direccion' => ['Acta de revisión por la alta dirección', 'FT-SST-REV-01', self::revisionDireccion()],
            'sociodemografica' => ['Encuesta sociodemográfica y de condiciones de salud', 'FT-SST-SOC-01', self::sociodemografica()],
            'gestion_cambio' => ['Gestión del cambio', 'FT-SST-GDC-01', self::gestionCambio()],
            'vulnerabilidad' => ['Análisis de vulnerabilidad del plan de emergencias', 'FT-SST-VUL-01', self::vulnerabilidad()],
            'plan_rescate' => ['Plan de rescate en alturas', 'FT-SST-RES-01', self::planRescate()],
            'rendicion_cuentas' => ['Rendición de cuentas en SST', 'FT-SST-RDC-01', self::rendicionCuentas()],
            'insp_caidas' => ['Inspección de equipos de protección contra caídas', 'FT-SST-INS-01', self::inspCaidas()],
            'insp_emergencias' => ['Inspección de botiquín, extintor y camilla', 'FT-SST-INS-02', self::inspEmergencias()],
            'insp_epp' => ['Inspección de elementos de protección personal', 'FT-SST-INS-03', self::inspEpp()],
            'desplazamiento' => ['Planificación de desplazamiento laboral', 'FT-PESV-DES-01', self::desplazamiento()],
            'insp_vias' => ['Inspección de vías internas y rutas frecuentes', 'FT-PESV-VIA-01', self::inspVias()],
        ];
    }

    private const BRM = ['opciones' => ['Bueno', 'Regular', 'Malo', 'No aplica'], 'fallas' => ['Malo'], 'alertas' => ['Regular']];

    private const CUMPLE = ['opciones' => ['Cumple', 'No cumple'], 'fallas' => ['No cumple'], 'alertas' => []];

    private const C = ['critico' => true];

    private const SINO = ['Si', 'No'];

    private const SINONA = ['Si', 'No', 'No aplica'];

    public const CATEGORIAS_FORMACION = ['SST', 'PESV (seguridad vial)'];

    public const PELIGROS = [
        '1. Caídas de personal a distinto nivel', '2. Caídas de personal al mismo nivel', '3. Caída de objetos por desplome',
        '4. Caída de objetos por manipulación', '5. Choques o golpes con o contra', '6. Cortes por herramientas u objetos',
        '7. Proyección de partículas', '8. Atrapamiento o aplastamiento', '9. Contacto con energías', '10. Trabajo en caliente',
        '11. Caídas de alturas', '12. Ingreso a espacio confinado', '13. Sobreesfuerzos', '14. Posturas prolongadas o incómodas',
        '15. Manipulación manual de cargas', '16. Movimientos repetitivos', '17. Exposición o contacto con sustancias',
        '18. Exposición a gases, vapores, polvo', '19. Contacto con agentes biológicos',
    ];

    /** Listas compartidas por el ATS y el permiso de alturas: lo que se marca en uno pasa igual al otro. */
    public const TIPOS_TRABAJO = [
        'Instalación de acometida al cliente', 'Mantenimiento o reparación de red', 'Tendido o retiro de fibra o cable',
        'Instalación o cambio de equipos en poste', 'Trabajo en torre', 'Trabajo en fachada, techo o cubierta', 'Otro',
    ];

    public const HERRAMIENTAS = [
        'Destornillador de pala', 'Destornillador de estrella', 'Alicate', 'Cortafrío', 'Llaves', 'Martillo', 'Taladro',
        'Cortadora de fibra', 'Pelacable de fibra / RG-6', 'Ponchadora RJ-45 / RG-6', 'Pesca o sonda', 'Power meter', 'VFL', 'OTDR', 'Multímetro',
    ];

    public const EPP_TAREA = [
        'Casco dieléctrico', 'Barbuquejo', 'Gafas de seguridad', 'Guantes de nailon con capa de nitrilo', 'Guantes dieléctricos', 'Guantes de vaqueta',
        'Botas de seguridad dieléctricas', 'Protector auditivo', 'Tapabocas o respirador', 'Chaleco reflectivo', 'Bloqueador solar',
    ];

    public const EQUIPOS_CAIDAS = [
        'Arnés dieléctrico', 'Eslinga de posicionamiento', 'Eslinga con absorbedor', 'Conector de anclaje (tie off)', 'Mosquetones',
        'Anclaje sobre torre', 'Anclaje sobre poste', 'Cuerdas elásticas', 'Descendedor', 'Línea de vida portátil (H)', 'Línea de vida portátil (V)',
        'Línea de vida fija horizontal', 'Línea de vida fija vertical', 'Línea de vida autorretráctil', 'Frenos', 'Sistema de poleas',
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
        $p = fn ($id, $label, $opciones, $extra = []) => ['id' => $id, 'label' => $label, 'tipo' => 'select', 'opciones' => $opciones, 'memoria' => false] + $extra;
        $malo = ['fallas' => ['Si'], 'critico' => true];

        return ['titulo' => 'Condición del conductor', 'ayuda' => 'Responde con sinceridad. Si hoy no estás bien para conducir, no salgas y avisa a tu jefe.', 'campos' => [
            $p('apto_salud', '¿Estás en condiciones de salud para conducir (sin malestar, dolor, mareo, fiebre ni lesiones)?', self::SINO, ['fallas' => ['No'], 'critico' => true]),
            $p('descanso', '¿Dormiste lo suficiente (al menos 6 horas) y te sientes descansado?', self::SINO, ['alertas' => ['No']]),
            $p('concentracion', '¿Te sientes concentrado y alerta para conducir?', self::SINO, ['fallas' => ['No'], 'critico' => true]),
            $p('medicamentos', '¿Tomaste hoy algún medicamento que cause sueño, mareo o afecte tus reflejos?', ['No', 'Si'], $malo),
            $p('alcohol', '¿Consumiste bebidas alcohólicas en las últimas 12 horas o sientes sus efectos (guayabo)?', ['No', 'Si'], $malo),
            $p('sustancias', '¿Consumiste sustancias psicoactivas (drogas)?', ['No', 'Si'], $malo),
            $p('estado_animo', '¿Cómo está hoy tu estado emocional?', ['Tranquilo', 'Preocupado o estresado', 'Muy alterado (rabia, tristeza o angustia)'],
                ['alertas' => ['Preocupado o estresado'], 'fallas' => ['Muy alterado (rabia, tristeza o angustia)'], 'critico' => true]),
        ]];
    }

    /** Mantenimientos con su evidencia y la pregunta final del conductor. */
    private static function cierrePreop(): array
    {
        $hubo = ['mantenimiento', ['Preventivo', 'Correctivo']];

        return [
            ['titulo' => 'Mantenimiento', 'ayuda' => 'Si se le hizo mantenimiento, queda en la hoja de vida del vehículo.', 'campos' => [
                ['id' => 'mantenimiento', 'label' => '¿Desde el último preoperacional se le hizo mantenimiento al vehículo?', 'tipo' => 'select', 'opciones' => ['No', 'Preventivo', 'Correctivo'], 'memoria' => false],
                ['id' => 'mant_detalle', 'label' => '¿Qué se le hizo y en qué taller?', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => false, 'si' => $hubo],
                ['id' => 'mant_evidencia', 'label' => 'Evidencia: factura, diagnóstico o fotos', 'tipo' => 'archivo', 'requerido' => true, 'si' => $hubo],
            ]],
            ['titulo' => 'Para terminar', 'campos' => [
                ['id' => 'condiciones_optimas', 'label' => '¿Considera que el vehículo está en condiciones óptimas para su operación?', 'tipo' => 'select',
                    'opciones' => self::SINO, 'fallas' => ['No'], 'critico' => true, 'memoria' => false, 'ayuda' => 'Si responde No, explique por qué.'],
                ['id' => 'observaciones', 'label' => 'Observaciones adicionales', 'tipo' => 'textarea'],
            ]],
        ];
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
            ...self::cierrePreop(),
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
            ...self::cierrePreop(),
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
            ...self::cierrePreop(),
        ]];
    }

    /** Tipo de trabajo, igual en el ATS y en el permiso. */
    private static function tipoTrabajo(): array
    {
        return [
            ['id' => 'tipo_trabajo', 'label' => 'Tipo de trabajo', 'tipo' => 'select', 'opciones' => self::TIPOS_TRABAJO, 'memoria' => true],
            ['id' => 'tipo_trabajo_otro', 'label' => '¿Cuál?', 'tipo' => 'text', 'requerido' => true, 'si' => ['tipo_trabajo', 'Otro']],
        ];
    }

    /** Condición de los trabajadores el día de la tarea: salud, medicamentos, alcohol y sustancias psicoactivas. */
    private static function condicionTrabajadores(): array
    {
        $no = fn ($id, $label) => ['id' => $id, 'label' => $label, 'tipo' => 'select', 'opciones' => self::SINO, 'fallas' => ['Si'], 'critico' => true, 'memoria' => false];

        return [
            $no('condicion_salud', '¿Algún trabajador presenta hoy una condición de salud que le impida hacer la tarea?'),
            $no('medicamentos', '¿Algún trabajador toma medicamentos que causen sueño, vértigo o mareo?'),
            $no('alcohol_drogas', '¿Algún trabajador está bajo efectos del alcohol o de sustancias psicoactivas, o consumió en las últimas 12 horas?'),
            ['id' => 'alcoholimetria', 'label' => 'Prueba de alcoholimetría', 'tipo' => 'select', 'opciones' => ['No se aplicó', 'Negativa', 'Positiva'],
                'fallas' => ['Positiva'], 'critico' => true, 'memoria' => false, 'requerido' => false],
        ];
    }

    /** Estado de herramientas y equipos antes de usarlos; lo que esté malo no se usa. */
    private static function verificacionEquipos(): array
    {
        $c = ['critico' => true, 'memoria' => false];

        return ['titulo' => 'Verificación del estado de herramientas y equipos', 'ayuda' => 'Revise cada elemento antes de usarlo. Lo que esté en mal estado no se usa.',
            'escala' => ['opciones' => ['Bueno', 'Malo', 'No aplica'], 'fallas' => ['Malo'], 'alertas' => []], 'campos' => self::checks([
                ['ver_manuales', 'Herramientas manuales completas, sin fisuras ni mangos sueltos', $c],
                ['ver_electricas', 'Herramientas eléctricas con aislamiento, clavija y cable sin daños', $c],
                ['ver_medicion', 'Equipos de medición (power meter, OTDR, multímetro) funcionando', ['memoria' => false]],
                ['ver_acceso', 'Escaleras o andamios sin deformaciones, con zapatas y seguros', $c],
                ['ver_caidas', 'Arnés, eslingas, conectores y línea de vida sin cortes, costuras rotas ni corrosión', $c],
                ['ver_epp', 'Elementos de protección personal completos y en buen estado', $c],
            ])];
    }

    /** Sistemas de acceso y medidas colectivas contra caídas, iguales en el ATS y el permiso. */
    private static function acceso(bool $requerido): array
    {
        $sinona = fn ($id, $label, $extra = []) => ['id' => $id, 'label' => $label, 'tipo' => 'select', 'opciones' => self::SINONA, 'memoria' => true, 'requerido' => $requerido] + $extra;

        return [
            'colectivas' => [
                $sinona('delimitacion', 'Delimitación del área'),
                $sinona('linea_advertencia', 'Línea de advertencia'),
                $sinona('desniveles', 'Manejo de desniveles'),
                $sinona('barandas', 'Barandas'),
                $sinona('control_acceso', 'Control de acceso'),
                $sinona('ayudante', 'Ayudante de seguridad'),
                $sinona('huecos', 'Control en superficies con huecos o aberturas'),
            ],
            'acceso' => [
                ['id' => 'escaleras', 'label' => 'Escaleras', 'tipo' => 'multi', 'opciones' => ['Escalera de extensión', 'Escalera de tijera', 'Escalera sencilla', 'Escalera fija']],
                ['id' => 'andamios', 'label' => 'Andamios', 'tipo' => 'multi', 'opciones' => ['Andamio multidireccional', 'Andamio de sistema o tubular', 'Andamio colgante', 'Andamio suspendido']],
                $sinona('andamio_ruedas', 'La base del andamio se encuentra sobre ruedas'),
                $sinona('andamio_escaleras', 'La configuración del andamio cuenta con escaleras'),
                ['id' => 'acceso_otro', 'label' => 'Otro sistema de acceso', 'tipo' => 'text', 'memoria' => true],
                $sinona('autoestables', '¿Los sistemas de acceso son autoestables y autosoportables?', ['fallas' => ['No']]),
            ],
            'caidas' => [
                $sinona('anclaje_por_trabajador', '¿Se cuenta con puntos de anclaje para cada trabajador?', ['fallas' => ['No'], 'critico' => true]),
                $sinona('anclajes_certificados', '¿Los puntos de anclaje se encuentran certificados?', ['fallas' => ['No']]),
                ['id' => 'equipos_caidas', 'label' => 'Sistemas de protección contra caídas y puntos de anclaje', 'tipo' => 'multi', 'opciones' => self::EQUIPOS_CAIDAS],
                ['id' => 'equipos_caidas_otro', 'label' => 'Otro equipo', 'tipo' => 'text', 'memoria' => true],
            ],
        ];
    }

    private static function herramientasYEpp(): array
    {
        return [
            ['id' => 'herramientas', 'label' => 'Herramientas y equipos a utilizar', 'tipo' => 'multi', 'opciones' => self::HERRAMIENTAS],
            ['id' => 'herramientas_otras', 'label' => 'Otras herramientas', 'tipo' => 'text', 'memoria' => true],
            ['id' => 'epp', 'label' => 'Elementos de protección personal', 'tipo' => 'multi', 'opciones' => self::EPP_TAREA],
            ['id' => 'epp_otros', 'label' => 'Otros EPP', 'tipo' => 'text', 'memoria' => true],
        ];
    }

    /**
     * FT-SST-038. Casi todo se marca: tipo de trabajo, herramientas, EPP, accesos y medidas usan las mismas listas y
     * los mismos campos del permiso de alturas, así que al crear uno desde el otro todo coincide.
     */
    public static function ats(): array
    {
        $sn = fn ($id, $label, $extra = []) => ['id' => $id, 'label' => $label, 'tipo' => 'select', 'opciones' => self::SINO, 'requerido' => false] + $extra;
        $acceso = self::acceso(false);

        return ['secciones' => [
            ['titulo' => 'Datos del trabajo', 'campos' => [
                ['id' => 'ciudad', 'label' => 'Ciudad o municipio', 'tipo' => 'text', 'memoria' => true, 'requerido' => true],
                ['id' => 'fecha', 'label' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'hoy' => true],
                ['id' => 'hora_inicio', 'label' => 'Hora de inicio', 'tipo' => 'time', 'requerido' => true, 'ahora' => true],
                ['id' => 'hora_fin', 'label' => 'Hora de finalización', 'tipo' => 'time'],
                ['id' => 'area', 'label' => 'Área o proceso', 'tipo' => 'text', 'memoria' => true],
                ['id' => 'ubicacion', 'label' => 'Ubicación y lugar del trabajo', 'tipo' => 'text', 'requerido' => true],
                ...self::tipoTrabajo(),
                ['id' => 'descripcion', 'label' => 'Descripción breve de la tarea', 'tipo' => 'textarea', 'requerido' => true],
                ['id' => 'permisos', 'label' => 'Para este trabajo se requiere permiso de', 'tipo' => 'multi', 'opciones' => ['Trabajo en alturas', 'Espacio confinado', 'Trabajo en caliente', 'Energías peligrosas', 'Eléctrico', 'Otro']],
            ]],
            ['titulo' => 'Trabajadores ejecutores', 'campos' => [
                ['id' => 'ejecutores', 'label' => 'Trabajadores que ejecutan la tarea', 'tipo' => 'trabajadores', 'rol_firma' => 'Ejecutor'],
            ]],
            ['titulo' => 'Condición de los trabajadores hoy', 'campos' => self::condicionTrabajadores()],
            ['titulo' => 'Herramientas, equipos y EPP', 'campos' => self::herramientasYEpp()],
            self::verificacionEquipos(),
            ['titulo' => 'Condiciones del área de trabajo', 'campos' => [
                $sn('hoyos', '¿Existen hoyos, grietas o superficies inestables en el área?', ['alertas' => ['Si']]),
                $sn('resbalar', '¿Hay peligro de resbalar o tropezar alrededor del área?', ['alertas' => ['Si']]),
                $sn('redes_energizadas', '¿Hay redes eléctricas energizadas cerca?', ['alertas' => ['Si']]),
                $sn('transito', '¿Hay tránsito de vehículos o peatones en el área?', ['alertas' => ['Si']]),
                $sn('clima', '¿Hay lluvia, tormenta eléctrica o viento fuerte?', ['alertas' => ['Si']]),
                $sn('distancias', '¿Se cumplen las distancias de seguridad?', ['fallas' => ['No']]),
                ['id' => 'otros_peligros', 'label' => 'Otros peligros en el lugar', 'tipo' => 'text'],
            ]],
            ['titulo' => 'Trabajo en alturas', 'ayuda' => 'Solo si la tarea es en alturas; si no, déjelo en blanco.', 'campos' => [
                ['id' => 'altura', 'label' => 'Altura aproximada del trabajo', 'tipo' => 'select', 'opciones' => ['De 2 a 4 m', 'De 4 a 10 m', 'De 10 a 20 m', 'Más de 20 m'], 'memoria' => true, 'requerido' => false],
                $sn('calculo_caida', '¿Se han realizado los cálculos de la distancia de caída?', ['fallas' => ['No']]),
                ...$acceso['caidas'], ...$acceso['acceso'], ...$acceso['colectivas'],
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
        $sino = fn ($id, $label, $falla, $extra = []) => ['id' => $id, 'label' => $label, 'tipo' => 'select', 'opciones' => self::SINO, 'fallas' => [$falla], 'critico' => true] + $extra;
        $acceso = self::acceso(true);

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
                ...self::tipoTrabajo(),
                ['id' => 'altura', 'label' => 'Altura aproximada del trabajo', 'tipo' => 'select', 'opciones' => ['De 2 a 4 m', 'De 4 a 10 m', 'De 10 a 20 m', 'Más de 20 m'], 'memoria' => true],
                $sino('seguridad_social', '¿Se verificó que la seguridad social de los trabajadores está vigente?', 'No'),
            ]],
            ['titulo' => 'Aptitud de los trabajadores', 'campos' => [
                $sino('examen_alturas', '¿Cuentan con examen médico ocupacional con énfasis en alturas?', 'No'),
                $sino('aptitud_psicofisica', '¿El examen médico certifica la aptitud psicofísica?', 'No'),
                $sino('certificacion', '¿Cuentan con certificación de capacitación o competencia vigente en alturas?', 'No'),
                ...self::condicionTrabajadores(),
                ['id' => 'aptitud_otros', 'label' => 'Otros', 'tipo' => 'text'],
            ]],
            ['titulo' => 'Descripción y procedimiento', 'campos' => [
                ['id' => 'procedimiento', 'label' => 'Descripción y procedimiento de la tarea', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => true],
            ]],
            ['titulo' => 'Medidas de prevención colectivas contra caídas', 'campos' => $acceso['colectivas']],
            ['titulo' => 'Sistemas de acceso', 'campos' => $acceso['acceso']],
            ['titulo' => 'Medidas de protección contra caídas', 'campos' => $acceso['caidas']],
            ['titulo' => 'EPP, herramientas y equipos', 'campos' => [
                ...self::herramientasYEpp(),
                ['id' => 'observaciones', 'label' => 'Observaciones', 'tipo' => 'textarea'],
            ]],
            self::verificacionEquipos(),
            ['titulo' => 'Responsables', 'campos' => [
                ['id' => 'autoriza', 'label' => 'Persona que autoriza el trabajo', 'tipo' => 'persona', 'requerido' => true],
                ['id' => 'resp_emergencias', 'label' => 'Responsable de activar el plan de emergencias', 'tipo' => 'persona', 'requerido' => true],
                ['id' => 'coordinador', 'label' => 'Coordinador de trabajo en alturas', 'tipo' => 'persona', 'requerido' => true],
                ['id' => 'ayudante_seguridad', 'label' => 'Ayudante de seguridad (cuando aplique)', 'tipo' => 'persona'],
            ]],
        ]];
    }

    /** FT-SST-057. Las firmas del jefe inmediato y de gestión humana son la aprobación. */
    public static function permiso(): array
    {
        return ['flujo' => 'firmas', 'firma_personal' => true, 'secciones' => [
            ['titulo' => 'Solicitante', 'campos' => [
                ['id' => 'empleado', 'label' => 'Empleado solicitante', 'tipo' => 'persona', 'requerido' => true, 'yo' => true, 'memoria' => false],
                ['id' => 'fecha_permiso', 'label' => 'Fecha del permiso', 'tipo' => 'date', 'requerido' => true],
            ]],
            ['titulo' => 'Tiempo de permiso', 'ayuda' => 'Por horas: hora de salida y de regreso. Por días: desde y hasta.', 'campos' => [
                ['id' => 'modalidad', 'label' => 'El permiso es por', 'tipo' => 'select', 'opciones' => ['Horas', 'Días'], 'requerido' => true, 'memoria' => false],
                ['id' => 'hora_salida', 'label' => 'Hora de salida', 'tipo' => 'time', 'si' => ['modalidad', 'Horas']],
                ['id' => 'hora_regreso', 'label' => 'Hora de regreso', 'tipo' => 'time', 'si' => ['modalidad', 'Horas']],
                ['id' => 'desde', 'label' => 'Desde', 'tipo' => 'date', 'si' => ['modalidad', 'Días']],
                ['id' => 'hasta', 'label' => 'Hasta', 'tipo' => 'date', 'si' => ['modalidad', 'Días']],
                ['id' => 'total_horas', 'label' => 'Total horas', 'tipo' => 'number', 'calculado' => true],
                ['id' => 'total_dias', 'label' => 'Total días', 'tipo' => 'number', 'calculado' => true],
            ]],
            ['titulo' => 'Motivo', 'campos' => [
                ['id' => 'motivo', 'label' => 'Motivo de salida', 'tipo' => 'select', 'requerido' => true, 'memoria' => false, 'opciones' => [
                    'Calamidad doméstica', 'Diligencia personal', 'Capacitación', 'Cita médica', 'Permiso compensado', 'Por estudios', 'Día de la familia', 'Otro',
                ]],
                ['id' => 'detalle', 'label' => 'Detalle del motivo', 'tipo' => 'textarea'],
            ]],
            ['titulo' => 'Para gestión humana', 'ayuda' => 'Solo gestión humana descuenta los permisos cruzados con horas extras.', 'campos' => [
                ['id' => 'remunerado', 'label' => 'Permiso remunerado', 'tipo' => 'select', 'opciones' => self::SINO, 'memoria' => false, 'requerido' => false],
                ['id' => 'horas_extras', 'label' => 'Cruza con horas extras', 'tipo' => 'select', 'opciones' => self::SINO, 'memoria' => false, 'requerido' => false],
                ['id' => 'observaciones', 'label' => 'Observaciones', 'tipo' => 'textarea', 'memoria' => false],
            ]],
            ['titulo' => 'Firmas', 'campos' => [
                ['id' => 'jefe', 'label' => 'Jefe inmediato', 'tipo' => 'persona', 'requerido' => true],
                ['id' => 'gestion_humana', 'label' => 'Auxiliar de gestión humana', 'tipo' => 'persona', 'requerido' => true],
            ]],
        ]];
    }

    /** Constancia de entrega de EPP con firma de quien recibe (Res. 2400 de 1979, art. 176-177; Decreto 1072, 2.2.4.6.24). */
    public static function epp(): array
    {
        return ['flujo' => 'registro', 'crean' => ['admin_sst', 'supervisor', 'gestion_humana'], 'secciones' => [
            ['titulo' => 'Entrega', 'campos' => [
                ['id' => 'trabajador', 'label' => 'Trabajador que recibe', 'tipo' => 'persona', 'rol_firma' => 'Recibe', 'requerido' => true, 'memoria' => false],
                ['id' => 'fecha', 'label' => 'Fecha de entrega', 'tipo' => 'date', 'requerido' => true, 'hoy' => true],
                ['id' => 'motivo', 'label' => 'Tipo de entrega', 'tipo' => 'select', 'requerido' => true, 'memoria' => false,
                    'opciones' => ['Primera entrega (ingreso)', 'Dotación periódica', 'Reposición por desgaste o daño', 'Reposición por pérdida']],
                ['id' => 'elementos', 'label' => 'Elementos entregados', 'tipo' => 'multi', 'requerido' => true, 'memoria' => false, 'opciones' => [
                    'Casco dieléctrico con barbuquejo', 'Gafas de seguridad', 'Guantes dieléctricos', 'Guantes de vaqueta', 'Guantes de nitrilo',
                    'Botas de seguridad dieléctricas', 'Arnés de cuerpo completo', 'Eslinga de posicionamiento', 'Eslinga con absorbedor de impacto',
                    'Conector de anclaje (tie off)', 'Mosquetones', 'Línea de vida', 'Protector auditivo', 'Tapabocas o respirador',
                    'Chaleco reflectivo', 'Impermeable', 'Bloqueador solar', 'Casco de motociclista', 'Rodilleras y coderas',
                ]],
                ['id' => 'otros', 'label' => 'Otros elementos y cantidades', 'tipo' => 'textarea', 'memoria' => false],
                ['id' => 'capacitado', 'label' => '¿Se explicó el uso, cuidado y reposición de los elementos?', 'tipo' => 'select', 'opciones' => self::SINO, 'fallas' => ['No'], 'requerido' => true, 'memoria' => false],
            ]],
            ['titulo' => 'Quien entrega', 'campos' => [
                ['id' => 'entrega', 'label' => 'Quien entrega', 'tipo' => 'persona', 'rol_firma' => 'Entrega', 'requerido' => true],
            ]],
        ]];
    }

    /** Capacitación, inducción o reinducción con asistencia firmada (Decreto 1072, 2.2.4.6.11; Res. 0312, ítems 1.2.1 a 1.2.3). */
    public static function capacitacion(): array
    {
        return ['flujo' => 'firmas', 'crean' => ['gerencia', 'supervisor', 'admin_sst', 'gestion_humana'], 'secciones' => [
            ['titulo' => 'Actividad', 'campos' => [
                ['id' => 'categoria', 'label' => 'Categoría', 'tipo' => 'select', 'requerido' => true, 'memoria' => false, 'opciones' => self::CATEGORIAS_FORMACION,
                    'ayuda' => 'Las de seguridad vial cuentan para el paso 10 y los indicadores de formación del PESV.'],
                ['id' => 'actividad_plan', 'label' => 'Actividad del plan anual que cumple', 'tipo' => 'actividad', 'memoria' => false,
                    'ayuda' => 'Al firmar el facilitador, la actividad queda ejecutada en el plan de trabajo.'],
                ['id' => 'tema', 'label' => 'Tema', 'tipo' => 'text', 'requerido' => true, 'memoria' => false],
                ['id' => 'tipo', 'label' => 'Tipo', 'tipo' => 'select', 'requerido' => true, 'memoria' => false,
                    'opciones' => ['Inducción', 'Reinducción', 'Capacitación', 'Entrenamiento', 'Simulacro', 'Charla de seguridad']],
                ['id' => 'fecha', 'label' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'hoy' => true],
                ['id' => 'duracion', 'label' => 'Duración (horas)', 'tipo' => 'number', 'requerido' => true, 'memoria' => false],
                ['id' => 'lugar', 'label' => 'Lugar o modalidad', 'tipo' => 'text'],
                ['id' => 'entidad', 'label' => 'Entidad que capacita (ARL, proveedor), si es externa', 'tipo' => 'text', 'memoria' => false],
                ['id' => 'contenido', 'label' => 'Contenido y objetivos', 'tipo' => 'textarea', 'memoria' => false],
                ['id' => 'programados', 'label' => 'Trabajadores programados', 'tipo' => 'number', 'requerido' => true, 'memoria' => false],
            ]],
            ['titulo' => 'Asistencia', 'campos' => [
                ['id' => 'asistentes', 'label' => 'Trabajadores convocados (cada uno confirma su asistencia con su firma)', 'tipo' => 'trabajadores', 'rol_firma' => 'Asistente', 'memoria' => false],
                ['id' => 'evaluacion', 'label' => '¿Se evaluó lo aprendido?', 'tipo' => 'select', 'opciones' => self::SINO, 'requerido' => true, 'memoria' => false],
                ['id' => 'aprobados', 'label' => 'Asistentes que aprobaron la evaluación', 'tipo' => 'number', 'memoria' => false, 'si' => ['evaluacion', 'Si']],
            ]],
            ['titulo' => 'Responsable', 'campos' => [
                ['id' => 'facilitador', 'label' => 'Facilitador o responsable', 'tipo' => 'persona', 'rol_firma' => 'Facilitador', 'requerido' => true],
            ]],
        ]];
    }

    /** Acta de COPASST, vigía o comité de convivencia (Res. 2013 de 1986, art. 7; Res. 3461 de 2025, reunión mensual). Firman los asistentes. */
    public static function actaComite(): array
    {
        return ['flujo' => 'firmas', 'secciones' => [
            ['titulo' => 'Reunión', 'campos' => [
                ['id' => 'comite', 'label' => 'Comité', 'tipo' => 'select', 'requerido' => true, 'opciones' => ['COPASST', 'Vigía de SST', 'Comité de convivencia laboral', 'Comité de seguridad vial']],
                ['id' => 'tipo', 'label' => 'Tipo de reunión', 'tipo' => 'select', 'requerido' => true, 'memoria' => false, 'opciones' => ['Ordinaria', 'Extraordinaria']],
                ['id' => 'fecha', 'label' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'hoy' => true],
                ['id' => 'lugar', 'label' => 'Lugar o medio', 'tipo' => 'text'],
                ['id' => 'asistentes', 'label' => 'Asistentes (cada uno firma)', 'tipo' => 'trabajadores', 'rol_firma' => 'Asistente'],
                ['id' => 'quorum', 'label' => '¿Hubo quórum?', 'tipo' => 'select', 'opciones' => self::SINO, 'requerido' => true, 'memoria' => false],
            ]],
            ['titulo' => 'Desarrollo', 'campos' => [
                ['id' => 'orden', 'label' => 'Orden del día', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => false],
                ['id' => 'desarrollo', 'label' => 'Desarrollo y decisiones', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => false],
                ['id' => 'seguimiento', 'label' => 'Seguimiento a compromisos anteriores', 'tipo' => 'textarea', 'memoria' => false],
                ['id' => 'compromisos', 'label' => 'Nuevos compromisos (qué, quién, cuándo)', 'tipo' => 'textarea', 'memoria' => false],
                ['id' => 'proxima', 'label' => 'Próxima reunión', 'tipo' => 'date', 'memoria' => false],
            ]],
            ['titulo' => 'Secretaría', 'campos' => [
                ['id' => 'secretario', 'label' => 'Secretario del comité', 'tipo' => 'persona', 'rol_firma' => 'Secretario', 'requerido' => true],
            ]],
        ]];
    }

    /**
     * Revisión anual por la alta dirección (Decreto 1072, 2.2.4.6.31). Los insumos (indicadores, estándares, plan, auditoría,
     * acciones) los arma el sistema en Revisión por la dirección; aquí queda lo que la gerencia concluye y decide. Firma el representante legal.
     */
    public static function revisionDireccion(): array
    {
        $r = fn ($id, $label) => ['id' => $id, 'label' => $label, 'tipo' => 'textarea', 'memoria' => false];

        return ['flujo' => 'firmas', 'secciones' => [
            ['titulo' => 'Revisión', 'campos' => [
                ['id' => 'periodo', 'label' => 'Período revisado', 'tipo' => 'text', 'requerido' => true, 'memoria' => false],
                ['id' => 'fecha', 'label' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'hoy' => true],
                ['id' => 'participantes', 'label' => 'Participantes (cada uno firma)', 'tipo' => 'trabajadores', 'rol_firma' => 'Participante', 'requerido' => false],
            ]],
            ['titulo' => 'Lo que se revisó (Decreto 1072, 2.2.4.6.31)', 'campos' => [
                $r('estrategias', 'Cumplimiento del plan de trabajo anual y si las estrategias lograron los objetivos y metas'),
                $r('recursos', 'Suficiencia de los recursos (financieros, técnicos y de personal)'),
                $r('indicadores', 'Resultados de los indicadores y de la autoevaluación de estándares mínimos'),
                $r('auditoria', 'Resultados de la auditoría y de las acciones correctivas, preventivas y de mejora'),
                $r('eventos', 'Accidentes, enfermedades laborales, ausentismo y resultados de la investigación'),
                $r('cambios', 'Cambios internos o externos (legales, procesos, personal) que afectan el SG-SST'),
                $r('participacion', 'Participación de los trabajadores y del COPASST o vigía, y comunicación del sistema'),
            ]],
            ['titulo' => 'Decisiones', 'campos' => [
                ['id' => 'conclusiones', 'label' => 'Conclusiones sobre la eficacia del SG-SST', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => false],
                ['id' => 'decisiones', 'label' => 'Decisiones y cambios a la política, objetivos o recursos (qué, quién, cuándo)', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => false],
                ['id' => 'comunicado', 'label' => '¿Se comunicarán los resultados al COPASST o vigía y al responsable del SG-SST?', 'tipo' => 'select', 'opciones' => self::SINO, 'requerido' => true, 'memoria' => false],
                ['id' => 'gerente', 'label' => 'Representante legal o gerente', 'tipo' => 'persona', 'rol_firma' => 'Representante legal', 'requerido' => true],
            ]],
        ]];
    }

    /** Perfil sociodemográfico y autorreporte de condiciones de salud (Decreto 1072, 2.2.4.6.16; Res. 0312, ítem 3.1.1). Lo llena cada trabajador. */
    public static function sociodemografica(): array
    {
        $s = fn ($id, $label, $opciones) => ['id' => $id, 'label' => $label, 'tipo' => 'select', 'opciones' => $opciones, 'requerido' => true, 'memoria' => false];

        return ['flujo' => 'registro', 'secciones' => [
            ['titulo' => 'Trabajador', 'ayuda' => 'Los datos se usan solo para el diagnóstico de condiciones de salud del SG-SST y se reportan de forma consolidada (Ley 1581 de 2012).', 'campos' => [
                ['id' => 'trabajador', 'label' => 'Trabajador', 'tipo' => 'persona', 'requerido' => true, 'yo' => true, 'memoria' => false],
                $s('edad', 'Edad', ['18 a 27 años', '28 a 37 años', '38 a 47 años', '48 años o más']),
                $s('sexo', 'Sexo', ['Femenino', 'Masculino', 'Prefiero no decir']),
                $s('estado_civil', 'Estado civil', ['Soltero(a)', 'Casado(a) o unión libre', 'Separado(a) o divorciado(a)', 'Viudo(a)']),
                $s('escolaridad', 'Escolaridad', ['Primaria', 'Bachillerato', 'Técnico o tecnólogo', 'Universitario', 'Posgrado']),
                $s('estrato', 'Estrato de la vivienda', ['1', '2', '3', '4', '5 o 6']),
                $s('vivienda', 'Vivienda', ['Propia', 'Arrendada', 'Familiar']),
                $s('personas_cargo', 'Personas a cargo', ['Ninguna', '1 a 2', '3 a 4', '5 o más']),
                $s('cabeza_hogar', '¿Es cabeza de hogar?', self::SINO),
                $s('antiguedad', 'Antigüedad en la empresa', ['Menos de 1 año', '1 a 5 años', '5 a 10 años', 'Más de 10 años']),
                $s('contrato', 'Tipo de contrato', ['Término indefinido', 'Término fijo', 'Obra o labor', 'Aprendiz']),
                $s('transporte', 'Medio de transporte al trabajo', ['Moto', 'Carro', 'Bicicleta', 'Transporte público', 'A pie']),
            ]],
            ['titulo' => 'Hábitos y salud', 'campos' => [
                $s('fuma', '¿Fuma?', self::SINO), $s('alcohol', 'Consumo de alcohol', ['No consume', 'Ocasional', 'Semanal o más']),
                $s('ejercicio', 'Actividad física de 30 minutos', ['Ninguna', '1 a 2 veces por semana', '3 o más veces por semana']),
                $s('tiempo_libre', 'Uso principal del tiempo libre', ['Familia', 'Deporte', 'Estudio', 'Otro trabajo', 'Descanso']),
                $s('enfermedad', '¿Tiene alguna enfermedad diagnosticada?', self::SINO),
                $s('sintomas', '¿Ha sentido en el último año dolor de espalda, cuello, manos o articulaciones relacionado con el trabajo?', self::SINO),
                $s('autoriza', 'Autorizo el uso de esta información para el SG-SST', ['Si']),
            ]],
        ]];
    }

    /** Gestión del cambio antes de implementar cambios internos o externos (Decreto 1072, 2.2.4.6.26). */
    public static function gestionCambio(): array
    {
        return ['flujo' => 'firmas', 'secciones' => [
            ['titulo' => 'Cambio', 'campos' => [
                ['id' => 'tipo', 'label' => 'Tipo de cambio', 'tipo' => 'select', 'requerido' => true, 'memoria' => false, 'opciones' => [
                    'Nuevo proceso o actividad', 'Cambio de instalaciones o sede', 'Equipos, herramientas o vehículos', 'Sustancias o materiales',
                    'Cambio en la planta de personal', 'Cambio legal', 'Cambio en métodos de trabajo', 'Otro']],
                ['id' => 'descripcion', 'label' => 'Descripción del cambio', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => false],
                ['id' => 'areas', 'label' => 'Procesos, áreas y trabajadores afectados', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => false],
                ['id' => 'fecha', 'label' => 'Fecha prevista de implementación', 'tipo' => 'date', 'requerido' => true, 'memoria' => false],
            ]],
            ['titulo' => 'Análisis del riesgo', 'campos' => [
                ['id' => 'peligros', 'label' => 'Peligros nuevos o modificados', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => false],
                ['id' => 'controles', 'label' => 'Controles que se aplicarán antes de implementar', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => false],
                ['id' => 'legal', 'label' => 'Requisitos legales que aplican', 'tipo' => 'textarea', 'memoria' => false],
                ['id' => 'matriz', 'label' => '¿Se debe actualizar la matriz de peligros?', 'tipo' => 'select', 'opciones' => self::SINO, 'requerido' => true, 'memoria' => false],
                ['id' => 'capacitacion', 'label' => 'Capacitación o comunicación necesaria', 'tipo' => 'textarea', 'memoria' => false],
                ['id' => 'recursos', 'label' => 'Recursos requeridos', 'tipo' => 'textarea', 'memoria' => false],
            ]],
            ['titulo' => 'Firmas', 'campos' => [
                ['id' => 'solicita', 'label' => 'Quien solicita el cambio', 'tipo' => 'persona', 'rol_firma' => 'Solicita', 'requerido' => true],
                ['id' => 'sst', 'label' => 'Responsable del SG-SST', 'tipo' => 'persona', 'rol_firma' => 'Revisa SST', 'requerido' => true],
                ['id' => 'aprueba', 'label' => 'Quien aprueba (gerencia)', 'tipo' => 'persona', 'rol_firma' => 'Aprueba', 'requerido' => true],
            ]],
        ]];
    }

    /** Análisis de vulnerabilidad por amenaza, base del plan de prevención y respuesta ante emergencias (Decreto 1072, 2.2.4.6.25). */
    public static function vulnerabilidad(): array
    {
        $prob = ['Posible', 'Probable', 'Inminente'];
        $vul = ['Baja', 'Media', 'Alta'];
        $amenaza = fn ($id, $label) => [
            ['id' => $id, 'label' => "{$label}: probabilidad", 'tipo' => 'select', 'opciones' => $prob, 'requerido' => true, 'alertas' => ['Inminente']],
            ['id' => "{$id}_v", 'label' => "{$label}: vulnerabilidad (personas, recursos, sistemas)", 'tipo' => 'select', 'opciones' => $vul, 'requerido' => true, 'alertas' => ['Alta']],
        ];

        return ['flujo' => 'firmas', 'secciones' => [
            ['titulo' => 'Sede', 'campos' => [
                ['id' => 'sede', 'label' => 'Sede analizada', 'tipo' => 'text', 'requerido' => true],
                ['id' => 'fecha', 'label' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'hoy' => true],
                ['id' => 'ocupantes', 'label' => 'Personas que ocupan la sede (trabajadores y visitantes)', 'tipo' => 'number', 'requerido' => true],
            ]],
            ['titulo' => 'Amenazas', 'ayuda' => 'Riesgo alto cuando la amenaza es probable o inminente y la vulnerabilidad es alta: priorícela en el plan.', 'campos' => array_merge(
                $amenaza('sismo', 'Sismo'), $amenaza('incendio', 'Incendio'), $amenaza('electrico', 'Riesgo eléctrico'),
                $amenaza('inundacion', 'Inundación'), $amenaza('transito', 'Accidente de tránsito'), $amenaza('orden_publico', 'Orden público o atraco'),
                $amenaza('caida_altura', 'Caída de altura con rescate'),
            )],
            ['titulo' => 'Recursos y conclusión', 'campos' => [
                ['id' => 'recursos', 'label' => 'Recursos disponibles (extintores, botiquines, camillas, alarma, rutas, punto de encuentro)', 'tipo' => 'textarea', 'requerido' => true],
                ['id' => 'prioridades', 'label' => 'Amenazas prioritarias y medidas del plan', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => false],
                ['id' => 'elabora', 'label' => 'Elaboró', 'tipo' => 'persona', 'rol_firma' => 'Elaboró', 'requerido' => true],
            ]],
        ]];
    }

    /** Plan de rescate para trabajo en alturas, obligatorio antes de ejecutar la tarea (Res. 4272 de 2021). */
    public static function planRescate(): array
    {
        return ['flujo' => 'firmas', 'secciones' => [
            ['titulo' => 'Tarea', 'campos' => [
                ['id' => 'tarea', 'label' => 'Tarea o tipo de trabajo', 'tipo' => 'text', 'requerido' => true],
                ['id' => 'lugar', 'label' => 'Lugar o tipo de estructura (poste, torre, fachada, techo)', 'tipo' => 'text', 'requerido' => true],
                ['id' => 'altura', 'label' => 'Altura máxima de trabajo (m)', 'tipo' => 'number', 'requerido' => true],
                ['id' => 'fecha', 'label' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'hoy' => true],
            ]],
            ['titulo' => 'Rescate', 'campos' => [
                ['id' => 'escenarios', 'label' => 'Escenarios posibles (trabajador suspendido, lesionado, inconsciente)', 'tipo' => 'textarea', 'requerido' => true],
                ['id' => 'equipos', 'label' => 'Equipos de rescate disponibles', 'tipo' => 'multi', 'requerido' => true, 'opciones' => [
                    'Kit de rescate con descendedor', 'Cuerda estática', 'Polea y bloqueador', 'Trípode o punto de anclaje', 'Camilla rígida',
                    'Inmovilizadores', 'Botiquín', 'Radio o celular con señal', 'Escalera de rescate']],
                ['id' => 'procedimiento', 'label' => 'Procedimiento paso a paso', 'tipo' => 'textarea', 'requerido' => true],
                ['id' => 'tiempo', 'label' => 'Tiempo máximo para llegar al suspendido (minutos)', 'tipo' => 'number', 'requerido' => true],
                ['id' => 'centro_medico', 'label' => 'Centro médico más cercano y teléfono de emergencia', 'tipo' => 'text', 'requerido' => true],
                ['id' => 'rescatistas', 'label' => 'Rescatistas entrenados (firman)', 'tipo' => 'trabajadores', 'rol_firma' => 'Rescatista'],
            ]],
            ['titulo' => 'Aprobación', 'campos' => [
                ['id' => 'coordinador', 'label' => 'Coordinador de trabajo en alturas', 'tipo' => 'persona', 'rol_firma' => 'Coordinador de alturas', 'requerido' => true],
            ]],
        ]];
    }

    /** Rendición de cuentas de quienes tienen responsabilidades en el SG-SST, al menos una vez al año (Decreto 1072, 2.2.4.6.8; Res. 0312, ítem 2.6.1). */
    public static function rendicionCuentas(): array
    {
        return ['flujo' => 'firmas', 'secciones' => [
            ['titulo' => 'Rendición', 'campos' => [
                ['id' => 'periodo', 'label' => 'Período', 'tipo' => 'text', 'requerido' => true, 'memoria' => false],
                ['id' => 'rinde', 'label' => 'Quien rinde cuentas', 'tipo' => 'persona', 'rol_firma' => 'Rinde cuentas', 'requerido' => true, 'memoria' => false],
                ['id' => 'cargo', 'label' => 'Cargo y responsabilidades en SST', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => false],
                ['id' => 'logros', 'label' => 'Cumplimiento y logros', 'tipo' => 'textarea', 'requerido' => true, 'memoria' => false],
                ['id' => 'pendientes', 'label' => 'Pendientes y dificultades', 'tipo' => 'textarea', 'memoria' => false],
                ['id' => 'compromisos', 'label' => 'Compromisos para el siguiente período', 'tipo' => 'textarea', 'memoria' => false],
                ['id' => 'recibe', 'label' => 'Ante quién rinde (jefe inmediato o gerencia)', 'tipo' => 'persona', 'rol_firma' => 'Recibe', 'requerido' => true],
            ]],
        ]];
    }

    /** Simulacro del plan de emergencias (Decreto 1072, 2.2.4.6.25; Res. 0312, ítem 5.1.1). */
    public static function simulacro(): array
    {
        return ['flujo' => 'firmas', 'secciones' => [
            ['titulo' => 'Simulacro', 'campos' => [
                ['id' => 'amenaza', 'label' => 'Emergencia simulada', 'tipo' => 'select', 'requerido' => true, 'memoria' => false,
                    'opciones' => ['Sismo', 'Incendio', 'Evacuación general', 'Atención de lesionado', 'Derrame de sustancia', 'Amenaza o atentado', 'Siniestro vial', 'Otra']],
                ['id' => 'sede', 'label' => 'Sede', 'tipo' => 'text', 'requerido' => true],
                ['id' => 'fecha', 'label' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'hoy' => true],
                ['id' => 'alarma', 'label' => 'Hora de la alarma', 'tipo' => 'time', 'requerido' => true, 'memoria' => false],
                ['id' => 'fin', 'label' => 'Hora en que llegó el último al punto de encuentro', 'tipo' => 'time', 'requerido' => true, 'memoria' => false],
                ['id' => 'personas', 'label' => 'Personas evacuadas', 'tipo' => 'number', 'requerido' => true, 'memoria' => false],
                ['id' => 'aviso', 'label' => '¿Se avisó previamente?', 'tipo' => 'select', 'opciones' => self::SINO, 'requerido' => true, 'memoria' => false],
            ]],
            ['titulo' => 'Evaluación', 'campos' => self::checks([
                ['alarma_audible', 'La alarma se escuchó en todas las áreas', self::CUMPLE],
                ['rutas', 'Las rutas de evacuación estaban despejadas y señalizadas', self::CUMPLE],
                ['brigada_actuo', 'La brigada actuó según el plan', self::CUMPLE],
                ['punto_encuentro', 'El punto de encuentro fue adecuado y se hizo el conteo', self::CUMPLE],
                ['equipos', 'Extintores, botiquín y camilla estaban disponibles', self::CUMPLE],
            ])],
            ['titulo' => 'Resultado', 'campos' => [
                ['id' => 'mejoras', 'label' => 'Oportunidades de mejora', 'tipo' => 'textarea', 'memoria' => false],
                ['id' => 'brigadistas', 'label' => 'Brigadistas que participaron', 'tipo' => 'trabajadores', 'rol_firma' => 'Brigadista', 'requerido' => false],
                ['id' => 'evaluador', 'label' => 'Coordinador o evaluador', 'tipo' => 'persona', 'rol_firma' => 'Evaluador', 'requerido' => true],
            ]],
        ]];
    }

    /** Inspección antes de cada uso y periódica de equipos contra caídas (Res. 4272 de 2021). */
    public static function inspCaidas(): array
    {
        $esc = ['opciones' => ['Cumple', 'No cumple', 'No aplica'], 'fallas' => ['No cumple'], 'alertas' => []];

        return ['flujo' => 'registro', 'secciones' => [
            ['titulo' => 'Equipo', 'campos' => [
                ['id' => 'tipo_inspeccion', 'label' => 'Tipo de inspección', 'tipo' => 'select', 'opciones' => ['Antes del uso', 'Periódica (persona competente)'], 'requerido' => true],
                ['id' => 'equipo', 'label' => 'Equipo inspeccionado', 'tipo' => 'select', 'requerido' => true, 'memoria' => true, 'opciones' => [
                    'Arnés de cuerpo completo', 'Eslinga de posicionamiento', 'Eslinga con absorbedor de impacto', 'Línea de vida autorretráctil',
                    'Conector de anclaje (tie off)', 'Mosquetón', 'Línea de vida portátil', 'Descendedor o freno',
                ]],
                ['id' => 'serial', 'label' => 'Serial o código interno', 'tipo' => 'text', 'requerido' => true, 'memoria' => true],
                ['id' => 'fabricante', 'label' => 'Fabricante y referencia', 'tipo' => 'text', 'memoria' => true],
                ['id' => 'fecha_fabricacion', 'label' => 'Fecha de fabricación', 'tipo' => 'date', 'memoria' => true],
            ]],
            ['titulo' => 'Cintas, cuerdas y costuras', 'escala' => $esc, 'campos' => self::checks([
                ['cintas', 'Sin cortes, quemaduras, deshilachado, decoloración o rigidez', self::C],
                ['costuras', 'Costuras completas, sin hilos rotos o sueltos', self::C],
                ['quimicos', 'Sin contacto con químicos, pintura o grasa', self::C],
                ['etiqueta', 'Etiqueta legible (fabricante, serial, norma, fecha)'],
            ])],
            ['titulo' => 'Partes metálicas', 'escala' => $esc, 'campos' => self::checks([
                ['argollas', 'Argollas en D sin deformación, fisuras ni corrosión', self::C],
                ['hebillas', 'Hebillas y ajustadores funcionan y aseguran', self::C],
                ['ganchos', 'Ganchos y mosquetones con cierre automático y doble seguro', self::C],
                ['bordes', 'Sin bordes filosos ni rebabas'],
            ])],
            ['titulo' => 'Absorbedor e indicadores', 'escala' => $esc, 'campos' => self::checks([
                ['absorbedor', 'Absorbedor de impacto sin activar ni abierto', self::C],
                ['indicador', 'Indicador de impacto sin activar (el equipo no ha detenido una caída)', self::C],
                ['retractil', 'Línea retráctil recoge y bloquea correctamente', self::C],
            ])],
            ['titulo' => 'Resultado', 'campos' => [
                ['id' => 'concepto', 'label' => 'Concepto', 'tipo' => 'select', 'opciones' => ['Apto para uso', 'Retirar de servicio'], 'fallas' => ['Retirar de servicio'], 'critico' => true, 'requerido' => true, 'memoria' => false],
                ['id' => 'observaciones', 'label' => 'Observaciones', 'tipo' => 'textarea'],
                ['id' => 'inspector', 'label' => 'Inspeccionado por', 'tipo' => 'persona', 'rol_firma' => 'Inspector', 'requerido' => true],
            ]],
        ]];
    }

    /** Recursos para emergencias (Decreto 1072, 2.2.4.6.25; Res. 0312, estándar de plan de emergencias). */
    /** PESV paso 15: planificación del desplazamiento laboral antes de salir. */
    public static function desplazamiento(): array
    {
        return ['flujo' => 'aprobacion', 'secciones' => [
            ['titulo' => 'Desplazamiento', 'campos' => [
                ['id' => 'conductor', 'label' => 'Conductor', 'tipo' => 'persona', 'rol_firma' => 'Conductor', 'requerido' => true, 'yo' => true],
                ['id' => 'fecha', 'label' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'hoy' => true],
                ['id' => 'vehiculo', 'label' => 'Vehículo (placa) o medio de transporte', 'tipo' => 'text', 'requerido' => true, 'memoria' => true],
                ['id' => 'origen', 'label' => 'Origen', 'tipo' => 'text', 'requerido' => true, 'memoria' => true],
                ['id' => 'destino', 'label' => 'Destino', 'tipo' => 'text', 'requerido' => true, 'memoria' => false],
                ['id' => 'ruta', 'label' => 'Ruta prevista (vías principales)', 'tipo' => 'textarea', 'memoria' => false],
                ['id' => 'km', 'label' => 'Distancia aproximada (km)', 'tipo' => 'number', 'requerido' => true, 'memoria' => false],
                ['id' => 'salida', 'label' => 'Hora de salida', 'tipo' => 'time', 'requerido' => true, 'memoria' => false],
                ['id' => 'llegada', 'label' => 'Hora estimada de llegada', 'tipo' => 'time', 'requerido' => true, 'memoria' => false],
            ]],
            ['titulo' => 'Antes de salir', 'escala' => ['opciones' => ['Sí', 'No'], 'fallas' => ['No'], 'alertas' => []], 'campos' => self::checks([
                ['preop', 'Se hizo la inspección preoperacional del vehículo', self::C],
                ['descanso', 'El conductor descansó y no supera la jornada máxima', self::C],
                ['pausas', 'Se planearon pausas cada 2 horas de conducción en trayectos largos'],
                ['clima', 'Se revisó el estado de las vías y el clima'],
                ['contacto', 'Se informó la ruta y el contacto de emergencia'],
                ['velocidad', 'Conoce los límites de velocidad de la ruta y de la empresa'],
            ])],
            ['titulo' => 'Riesgos', 'campos' => [
                ['id' => 'riesgos', 'label' => 'Puntos críticos o riesgos de la ruta', 'tipo' => 'textarea', 'memoria' => false],
                ['id' => 'aprueba', 'label' => 'Autoriza el desplazamiento', 'tipo' => 'persona', 'rol_firma' => 'Autoriza', 'requerido' => true],
            ]],
        ]];
    }

    /** PESV paso 14: vías seguras administradas por la organización y rutas frecuentes. */
    public static function inspVias(): array
    {
        $esc = ['opciones' => ['Cumple', 'No cumple', 'No aplica'], 'fallas' => ['No cumple'], 'alertas' => []];

        return ['flujo' => 'registro', 'secciones' => [
            ['titulo' => 'Vía', 'campos' => [
                ['id' => 'via', 'label' => 'Vía, tramo o parqueadero inspeccionado', 'tipo' => 'text', 'requerido' => true, 'memoria' => true],
                ['id' => 'tipo_via', 'label' => 'Tipo', 'tipo' => 'select', 'requerido' => true, 'memoria' => true,
                    'opciones' => ['Vía interna de la empresa', 'Parqueadero', 'Ruta frecuente externa', 'Entorno próximo a la sede']],
            ]],
            ['titulo' => 'Condiciones', 'escala' => $esc, 'campos' => self::checks([
                ['superficie', 'Superficie sin huecos, derrames ni obstáculos', self::C],
                ['senalizacion', 'Señalización vertical y horizontal visible'],
                ['velocidad', 'Límite de velocidad señalizado'],
                ['peatones', 'Zonas peatonales separadas de las vehiculares', self::C],
                ['iluminacion', 'Iluminación suficiente'],
                ['parqueo', 'Parqueo demarcado, en reversa y con salida despejada'],
                ['drenaje', 'Drenaje adecuado, sin encharcamientos'],
            ])],
            ['titulo' => 'Resultado', 'campos' => [
                ['id' => 'puntos_criticos', 'label' => 'Puntos críticos encontrados', 'tipo' => 'textarea'],
                ['id' => 'recomendaciones', 'label' => 'Recomendaciones', 'tipo' => 'textarea'],
                ['id' => 'inspector', 'label' => 'Inspeccionado por', 'tipo' => 'persona', 'rol_firma' => 'Inspector', 'requerido' => true],
            ]],
        ]];
    }

    public static function inspEmergencias(): array
    {
        $esc = ['opciones' => ['Cumple', 'No cumple', 'No aplica'], 'fallas' => ['No cumple'], 'alertas' => []];

        return ['flujo' => 'registro', 'crean' => ['admin_sst', 'supervisor', 'gerencia'], 'secciones' => [
            ['titulo' => 'Lugar', 'campos' => [
                ['id' => 'ubicacion', 'label' => 'Sede, área o vehículo', 'tipo' => 'text', 'requerido' => true, 'memoria' => true],
            ]],
            ['titulo' => 'Extintor', 'escala' => $esc, 'campos' => [
                ...self::checks([
                    ['ext_acceso', 'Visible, señalizado y sin obstáculos'],
                    ['ext_presion', 'Manómetro en zona verde', self::C],
                    ['ext_sello', 'Pasador y sello de seguridad en su sitio'],
                    ['ext_cuerpo', 'Cilindro, manguera y boquilla en buen estado'],
                ]),
                ['id' => 'ext_vence', 'label' => 'Fecha de vencimiento de la recarga', 'tipo' => 'date', 'memoria' => true],
            ]],
            ['titulo' => 'Botiquín', 'escala' => $esc, 'campos' => self::checks([
                ['bot_completo', 'Elementos completos según el listado'],
                ['bot_vencidos', 'Sin elementos vencidos'],
                ['bot_limpio', 'Limpio, ordenado y señalizado'],
            ])],
            ['titulo' => 'Camilla', 'escala' => $esc, 'campos' => self::checks([
                ['cam_estado', 'Camilla sin daños, con inmovilizadores y correas'],
                ['cam_acceso', 'Ubicada en lugar accesible y señalizado'],
            ])],
            ['titulo' => 'Responsable', 'campos' => [
                ['id' => 'observaciones', 'label' => 'Observaciones', 'tipo' => 'textarea'],
                ['id' => 'inspector', 'label' => 'Inspeccionado por', 'tipo' => 'persona', 'rol_firma' => 'Inspector', 'requerido' => true],
            ]],
        ]];
    }

    /** Inspección de los EPP en uso: la hace el mismo trabajador o su supervisor (Res. 2400 de 1979, art. 176). */
    public static function inspEpp(): array
    {
        $esc = ['opciones' => ['Cumple', 'No cumple', 'No aplica'], 'fallas' => ['No cumple'], 'alertas' => []];

        return ['flujo' => 'registro', 'secciones' => [
            ['titulo' => 'Elementos', 'escala' => $esc, 'campos' => self::checks([
                ['casco', 'Casco sin fisuras ni golpes, con suspensión y barbuquejo', self::C],
                ['gafas', 'Gafas limpias, sin rayones que impidan ver'],
                ['guantes', 'Guantes sin rotos, quemaduras ni desgaste'],
                ['botas', 'Botas con suela, puntera y cordones en buen estado', self::C],
                ['dielectricos', 'Elementos dieléctricos sin perforaciones ni humedad', self::C],
                ['ropa', 'Ropa de trabajo y chaleco reflectivo en buen estado'],
                ['auditiva', 'Protección auditiva completa y limpia'],
                ['respiratoria', 'Tapabocas o respirador limpio y con filtros vigentes'],
                ['almacenamiento', 'Los EPP se guardan limpios y en un lugar adecuado'],
            ])],
            ['titulo' => 'Resultado', 'campos' => [
                ['id' => 'reponer', 'label' => 'Elementos que se deben reponer', 'tipo' => 'multi', 'memoria' => false, 'requerido' => false,
                    'opciones' => ['Casco', 'Gafas', 'Guantes', 'Botas', 'Ropa o chaleco', 'Protector auditivo', 'Tapabocas o respirador']],
                ['id' => 'observaciones', 'label' => 'Observaciones', 'tipo' => 'textarea'],
                ['id' => 'inspector', 'label' => 'Inspeccionado por', 'tipo' => 'persona', 'rol_firma' => 'Inspector', 'requerido' => true, 'yo' => true],
            ]],
        ]];
    }

    /** Punto de partida de una inspección nueva creada por la empresa. */
    public static function inspeccionVacia(): array
    {
        return ['flujo' => 'registro', 'secciones' => [
            ['titulo' => 'Lugar o equipo', 'campos' => [
                ['id' => 'ubicacion', 'label' => 'Lugar, área o equipo inspeccionado', 'tipo' => 'text', 'requerido' => true, 'memoria' => true],
            ]],
            ['titulo' => 'Ítems', 'escala' => ['opciones' => ['Cumple', 'No cumple', 'No aplica'], 'fallas' => ['No cumple'], 'alertas' => []], 'campos' => [
                ['id' => 'item_1', 'label' => 'Primer ítem a revisar', 'tipo' => 'check'],
            ]],
            ['titulo' => 'Responsable', 'campos' => [
                ['id' => 'observaciones', 'label' => 'Observaciones', 'tipo' => 'textarea'],
                ['id' => 'inspector', 'label' => 'Inspeccionado por', 'tipo' => 'persona', 'rol_firma' => 'Inspector', 'requerido' => true],
            ]],
        ]];
    }
}
