<?php

namespace App\Support\Inclusion;

/**
 * Catálogo pedagógico con el que se generan los formatos del PIAR (Decreto 1421 de 2017).
 *
 * Cada perfil se reconoce en el diagnóstico escrito por el docente (por nombre o código CIE-10) y aporta:
 * descripción pedagógica, barreras, apoyos, ajustes razonables (curriculares, didácticos y evaluativos),
 * ajustes por área, actividades en casa, compromisos y los parámetros que se aplican solos en la plataforma.
 *
 * Es orientación pedagógica, no clínica: no reemplaza la valoración de los profesionales de salud.
 */
final class PiarCatalog
{
    /** Categorías de discapacidad del Decreto 1421 de 2017 (para el SIMAT). */
    public const DISABILITY = 'discapacidad';

    /** Condiciones que no son discapacidad en el Decreto 1421, pero para las que el colegio elabora un plan de ajustes. */
    public const OTHER = 'otra';

    /** @return array<string, array<string, mixed>> */
    public static function profiles(): array
    {
        return [
            'intelectual' => [
                'label' => 'Discapacidad intelectual',
                'kind' => self::DISABILITY,
                'patterns' => ['discapacidad intelectual', 'discapacidad cognitiva', 'deficit cognitivo', 'retardo mental', 'retraso mental', 'sindrome de down', 'trisomia 21', 'sindrome x fragil', 'funcionamiento intelectual limite'],
                'cie10' => ['F70', 'F71', 'F72', 'F73', 'F78', 'F79', 'Q90'],
                'description' => 'Presenta limitaciones en el funcionamiento intelectual y en la conducta adaptativa que influyen en el ritmo con el que comprende conceptos abstractos, generaliza lo aprendido y resuelve problemas nuevos. Aprende mejor con material concreto, rutinas estables y pasos cortos.',
                'curricular_flexibility' => true,
                'barriers' => [
                    'Explicaciones extensas y abstractas, sin apoyo visual ni material concreto.',
                    'Ritmo de la clase y volumen de contenidos iguales para todo el grupo.',
                    'Evaluaciones escritas largas, con preguntas de varias instrucciones.',
                    'Expectativas bajas o sobreprotección que limitan su participación.',
                ],
                'supports' => [
                    'Material concreto y manipulable, láminas, pictogramas y organizadores gráficos.',
                    'Guías de trabajo con instrucciones cortas, en pasos numerados y con ejemplos resueltos.',
                    'Acompañamiento del docente de apoyo pedagógico y trabajo con un compañero tutor.',
                ],
                'curricular' => [
                    'Priorizar los aprendizajes esenciales (DBA básicos) de cada periodo y reducir la cantidad de contenidos, sin cambiar el sentido del área.',
                    'Formular logros alcanzables y observables, graduados de lo concreto a lo abstracto.',
                ],
                'didactic' => [
                    'Presentar cada tema con material concreto antes de pasar a la representación gráfica y simbólica.',
                    'Dar una instrucción a la vez, verificar la comprensión y repetir con otras palabras.',
                    'Mantener rutinas estables y anticipar los cambios de actividad.',
                    'Reforzar el vocabulario nuevo con imágenes y relacionarlo con la vida diaria.',
                ],
                'evaluative' => [
                    'Evaluar con los logros ajustados del PIAR, no con los del grupo.',
                    'Usar evaluaciones cortas, con menos ítems, lectura en voz alta de los enunciados y apoyo visual.',
                    'Combinar la prueba escrita con evidencias orales, prácticas y de desempeño.',
                    'Dar tiempo adicional y permitir presentar la evaluación por partes.',
                ],
                'by_area' => [
                    'MAT' => ['Trabajar el número y las operaciones con material concreto (ábaco, regletas, dinero didáctico) y problemas de la vida diaria.', 'Permitir tabla de multiplicar o calculadora cuando el objetivo no sea el cálculo.'],
                    'HUM' => ['Usar textos cortos, con imágenes y vocabulario sencillo; preguntas literales antes que inferenciales.'],
                    'CNA' => ['Partir de la observación directa y la experimentación guiada con pasos ilustrados.'],
                    'SOC' => ['Apoyar con mapas, líneas de tiempo ilustradas y relatos cercanos a su entorno.'],
                ],
                'home' => [
                    'Repasar en casa, con material concreto, lo trabajado en clase durante 15 a 20 minutos diarios.',
                    'Asignarle tareas del hogar con pasos claros para fortalecer su autonomía.',
                ],
                'family' => ['Acompañar el repaso diario en casa según la guía enviada por los docentes.'],
                'accommodations' => ['extra_time_pct' => 50, 'extra_days' => 3, 'read_aloud' => true, 'large_text' => false],
            ],

            'tea' => [
                'label' => 'Trastorno del espectro autista (TEA)',
                'kind' => self::DISABILITY,
                'patterns' => ['espectro autista', 'autismo', 'autista', 'tea', 'asperger', 'trastorno generalizado del desarrollo'],
                'cie10' => ['F84'],
                'description' => 'Presenta diferencias en la comunicación e interacción social y patrones de comportamiento, intereses o actividades restringidos o repetitivos. Puede tener sensibilidad a estímulos sensoriales (ruido, luz, contacto) y necesitar anticipación de las rutinas.',
                'curricular_flexibility' => false,
                'barriers' => [
                    'Cambios de rutina o de espacio sin anticipación.',
                    'Ambientes ruidosos o con mucho estímulo visual.',
                    'Instrucciones implícitas, lenguaje figurado o ironías sin explicación.',
                    'Trabajos en grupo sin roles definidos.',
                ],
                'supports' => [
                    'Agenda visual de la jornada y anticipación de cambios.',
                    'Espacio de regulación o pausa sensorial acordado con el estudiante.',
                    'Roles claros en el trabajo en grupo y un compañero de apoyo.',
                ],
                'curricular' => ['Mantener los logros del grado; usar sus intereses particulares como puerta de entrada a los temas.'],
                'didactic' => [
                    'Anticipar la estructura de la clase al inicio (qué se hará y en qué orden).',
                    'Dar instrucciones explícitas, literales y por escrito, además de orales.',
                    'Ubicarlo lejos de fuentes de ruido y permitir pausas breves acordadas.',
                    'Asignar roles concretos en el trabajo colaborativo.',
                ],
                'evaluative' => [
                    'Presentar las preguntas de forma literal y una a la vez, sin dobles sentidos.',
                    'Permitir presentar la evaluación en un espacio tranquilo y con tiempo adicional.',
                    'Valorar el contenido por encima de la forma en exposiciones orales.',
                ],
                'by_area' => [
                    'EFI' => ['Anticipar las reglas de los juegos y permitir actividades individuales o en grupos pequeños cuando el ruido lo afecte.'],
                    'HUM' => ['Explicar expresiones figuradas y apoyar la comprensión de intenciones de los personajes.'],
                    'ART' => ['Respetar la sensibilidad a texturas o sonidos y ofrecer materiales alternativos.'],
                ],
                'home' => ['Revisar con el estudiante la agenda del día siguiente y preparar los materiales.', 'Practicar situaciones sociales cotidianas (saludar, pedir ayuda, esperar turno).'],
                'family' => ['Informar a la institución los cambios en rutinas, medicación o terapias que puedan afectarlo.'],
                'accommodations' => ['extra_time_pct' => 25, 'extra_days' => 2, 'read_aloud' => false, 'large_text' => false],
            ],

            'tdah' => [
                'label' => 'Trastorno por déficit de atención e hiperactividad (TDAH)',
                'kind' => self::OTHER,
                'patterns' => ['deficit de atencion', 'tdah', 'tda', 'hiperactividad', 'hiperquinesia', 'trastorno de la atencion'],
                'cie10' => ['F90'],
                'description' => 'Presenta dificultades para mantener la atención, organizar las tareas y regular la actividad motora o la impulsividad. Rinde mejor con tareas cortas, retroalimentación frecuente y oportunidades de movimiento.',
                'curricular_flexibility' => false,
                'barriers' => [
                    'Tareas largas sin pausas ni puntos de control.',
                    'Ubicación cerca de ventanas, puertas o compañeros que lo distraen.',
                    'Instrucciones múltiples dadas una sola vez y solo de forma oral.',
                    'Sanciones por moverse en lugar de canalizar el movimiento.',
                ],
                'supports' => [
                    'Ubicación cerca del docente y lejos de distractores.',
                    'Agenda o lista de chequeo para organizar tareas y materiales.',
                    'Pausas activas y encargos que le permitan moverse.',
                ],
                'curricular' => ['Mantener los logros del grado; dividir las actividades largas en partes con entregas parciales.'],
                'didactic' => [
                    'Dar instrucciones cortas, una a la vez, y pedirle que las repita.',
                    'Dividir las actividades en tramos de 10 a 15 minutos con verificación.',
                    'Usar recordatorios visuales, temporizador y retroalimentación inmediata.',
                    'Asignarle responsabilidades que impliquen movimiento (repartir material, borrar el tablero).',
                ],
                'evaluative' => [
                    'Dar tiempo adicional y permitir presentar la evaluación por partes.',
                    'Presentar pocas preguntas por página, resaltando las palabras clave.',
                    'Ofrecer un espacio con pocos distractores para las pruebas.',
                ],
                'by_area' => [
                    'MAT' => ['Resaltar los signos de las operaciones y pedir revisar el procedimiento antes de entregar.'],
                    'HUM' => ['Dividir la lectura en fragmentos con preguntas intermedias.'],
                ],
                'home' => ['Establecer un horario y un lugar fijo de estudio, sin pantallas, con pausas cada 20 minutos.', 'Revisar a diario la agenda escolar con el estudiante.'],
                'family' => ['Revisar la agenda escolar a diario y firmarla.'],
                'accommodations' => ['extra_time_pct' => 50, 'extra_days' => 2, 'read_aloud' => false, 'large_text' => false],
            ],

            'aprendizaje' => [
                'label' => 'Trastorno específico del aprendizaje (dislexia, disgrafía o discalculia)',
                'kind' => self::OTHER,
                'patterns' => ['dislexia', 'disortografia', 'disgrafia', 'discalculia', 'trastorno especifico del aprendizaje', 'trastorno del aprendizaje', 'dificultad especifica del aprendizaje', 'trastorno de la lectura', 'trastorno del calculo'],
                'cie10' => ['F81'],
                'description' => 'Presenta dificultades persistentes en la lectura, la escritura o el cálculo, que no se explican por su capacidad intelectual ni por falta de oportunidades de aprendizaje. Comprende mejor cuando la información llega por varias vías (oral, visual, manipulativa).',
                'curricular_flexibility' => false,
                'barriers' => [
                    'Evaluaciones que dependen solo de la lectura o la escritura extensa.',
                    'Penalizar la ortografía o la caligrafía en áreas donde no es el objetivo.',
                    'Leer en voz alta frente al grupo sin preparación previa.',
                    'Copiar del tablero grandes cantidades de texto.',
                ],
                'supports' => [
                    'Lectura en voz alta de enunciados y textos (por el docente o con lector de pantalla).',
                    'Guías impresas en lugar de copiar del tablero.',
                    'Tablas de apoyo (fórmulas, tablas de multiplicar, reglas ortográficas) según la dificultad.',
                ],
                'curricular' => ['Mantener los logros del grado; ajustar la forma de acceder a la información y de demostrar lo aprendido.'],
                'didactic' => [
                    'Leer en voz alta las instrucciones y los textos clave.',
                    'Entregar el contenido impreso o digital, con letra clara y buen espaciado.',
                    'Usar esquemas, mapas conceptuales y apoyos visuales.',
                    'Permitir el uso de herramientas como corrector ortográfico, calculadora o grabadora.',
                ],
                'evaluative' => [
                    'Leer en voz alta los enunciados de las pruebas.',
                    'No descontar por ortografía o caligrafía cuando no sea el objetivo de la evaluación.',
                    'Permitir respuestas orales o de selección en lugar de respuestas escritas extensas, con tiempo adicional.',
                ],
                'by_area' => [
                    'HUM' => ['Trabajar la conciencia fonológica y la lectura con textos de su nivel; valorar la comprensión de forma oral.'],
                    'MAT' => ['Permitir tabla de multiplicar o calculadora y valorar el razonamiento y el procedimiento.'],
                    'ING' => ['Priorizar la comprensión oral y el vocabulario; reducir la exigencia de escritura.'],
                ],
                'home' => ['Leer juntos en voz alta 15 minutos diarios textos de su interés.', 'Usar audiolibros y juegos de palabras o de números.'],
                'family' => ['Acompañar la lectura diaria en casa.'],
                'accommodations' => ['extra_time_pct' => 50, 'extra_days' => 2, 'read_aloud' => true, 'large_text' => false],
            ],

            'auditiva' => [
                'label' => 'Discapacidad auditiva',
                'kind' => self::DISABILITY,
                'patterns' => ['discapacidad auditiva', 'hipoacusia', 'sordera', 'sordo', 'perdida auditiva', 'implante coclear', 'audifono', 'lengua de senas'],
                'cie10' => ['H90', 'H91'],
                'description' => 'Presenta una pérdida auditiva que limita el acceso a la información oral. Según su caso se comunica en lengua de señas colombiana o en castellano oral con apoyo de audífono o implante, y se apoya en la lectura labiofacial y en la información visual.',
                'curricular_flexibility' => false,
                'barriers' => [
                    'Explicaciones solo orales, de espaldas al grupo o con ruido de fondo.',
                    'Videos y audios sin subtítulos.',
                    'Ausencia de intérprete o modelo lingüístico cuando usa lengua de señas.',
                    'Evaluaciones de comprensión oral sin alternativa visual.',
                ],
                'supports' => [
                    'Intérprete de lengua de señas o modelo lingüístico, si el estudiante es usuario de la LSC.',
                    'Ubicación en primera fila, con buena luz y vista al rostro del docente.',
                    'Material escrito y visual de cada tema; subtítulos en los videos.',
                ],
                'curricular' => ['Mantener los logros del grado; en Inglés y Lengua castellana, priorizar la lectura y la escritura sobre la escucha.'],
                'didactic' => [
                    'Hablar de frente, sin cubrirse la boca, y escribir en el tablero las palabras clave.',
                    'Usar videos con subtítulos y apoyos visuales en cada explicación.',
                    'Verificar la comprensión con preguntas directas y por escrito.',
                    'Reducir el ruido del aula y organizar las intervenciones por turnos.',
                ],
                'evaluative' => [
                    'Presentar las instrucciones por escrito y, si aplica, interpretadas en lengua de señas.',
                    'Reemplazar las pruebas de escucha por pruebas de lectura o visuales.',
                    'Valorar el contenido de las respuestas escritas sin penalizar la estructura del castellano escrito.',
                ],
                'by_area' => [
                    'HUM' => ['Valorar la producción escrita por su contenido; el castellano es su segunda lengua si usa la LSC.'],
                    'ING' => ['Sustituir la comprensión auditiva por comprensión de lectura y vocabulario visual.'],
                    'EFI' => ['Acordar señales visuales para iniciar y detener los juegos.'],
                    'ART' => ['En música, trabajar el ritmo con vibraciones y apoyos visuales.'],
                ],
                'home' => ['Reforzar en casa el vocabulario nuevo con imágenes y, si aplica, en lengua de señas.'],
                'family' => ['Mantener al día el audífono o implante y asistir a los controles.'],
                'accommodations' => ['extra_time_pct' => 25, 'extra_days' => 1, 'read_aloud' => false, 'large_text' => false],
            ],

            'visual' => [
                'label' => 'Discapacidad visual (ceguera o baja visión)',
                'kind' => self::DISABILITY,
                'patterns' => ['discapacidad visual', 'baja vision', 'ceguera', 'ciego', 'invidente', 'perdida visual', 'retinopatia', 'nistagmo', 'glaucoma congenito'],
                'cie10' => ['H54'],
                'description' => 'Presenta una limitación visual que dificulta el acceso a la información escrita y gráfica. Según su caso usa macrotipo (letra ampliada), lupa, braille o lector de pantalla, y se apoya en la información auditiva y táctil.',
                'curricular_flexibility' => false,
                'barriers' => [
                    'Material impreso en letra pequeña, con poco contraste o solo gráfico.',
                    'Explicaciones apoyadas en señalar el tablero («esto», «aquí») sin describir.',
                    'Desplazamientos por espacios con obstáculos o sin orientación.',
                    'Pruebas con imágenes sin descripción.',
                ],
                'supports' => [
                    'Material en macrotipo, alto contraste, braille o formato digital accesible.',
                    'Lupa, atril, lector de pantalla o tableta con ampliación.',
                    'Ubicación con buena iluminación y cerca del tablero; orientación y movilidad en la institución.',
                ],
                'curricular' => ['Mantener los logros del grado; ajustar los medios de acceso a la información.'],
                'didactic' => [
                    'Verbalizar lo que se escribe o señala en el tablero.',
                    'Entregar el material ampliado o en formato digital antes de la clase.',
                    'Describir imágenes, gráficos y videos.',
                    'Usar material en relieve o manipulable para mapas, figuras y esquemas.',
                ],
                'evaluative' => [
                    'Presentar las pruebas en macrotipo, braille o formato digital, o leerlas en voz alta.',
                    'Describir o adaptar en relieve las imágenes de las preguntas.',
                    'Dar tiempo adicional y permitir respuestas orales.',
                ],
                'by_area' => [
                    'MAT' => ['Usar ábaco, figuras geométricas en relieve y gráficos táctiles.'],
                    'CNA' => ['Adaptar los laboratorios con material táctil y descripciones verbales.'],
                    'SOC' => ['Usar mapas en relieve y descripciones verbales.'],
                    'EFI' => ['Adaptar los juegos con balones sonoros, guía y referencias auditivas.'],
                    'ART' => ['Privilegiar técnicas táctiles (modelado, collage con texturas).'],
                ],
                'home' => ['Fortalecer el uso de las herramientas tiflológicas (braille, ábaco, lector de pantalla) y la autonomía en desplazamientos.'],
                'family' => ['Asistir a los controles de optometría o de baja visión y mantener las ayudas ópticas.'],
                'accommodations' => ['extra_time_pct' => 50, 'extra_days' => 2, 'read_aloud' => true, 'large_text' => true],
            ],

            'sordoceguera' => [
                'label' => 'Sordoceguera',
                'kind' => self::DISABILITY,
                'patterns' => ['sordoceguera', 'sordociego'],
                'cie10' => [],
                'description' => 'Presenta una limitación combinada auditiva y visual que afecta la comunicación, el acceso a la información y la movilidad. Requiere sistemas de comunicación táctiles o adaptados y la mediación de un guía intérprete.',
                'curricular_flexibility' => true,
                'barriers' => ['Ausencia de guía intérprete o mediador.', 'Material solo visual u oral.', 'Espacios sin señalización táctil.'],
                'supports' => ['Guía intérprete o mediador.', 'Sistemas de comunicación táctiles y material en relieve.', 'Rutinas y espacios estables.'],
                'curricular' => ['Priorizar los aprendizajes esenciales y la comunicación funcional.'],
                'didactic' => ['Trabajar con objetos reales y referencias táctiles.', 'Dar tiempo para explorar el material.', 'Anticipar cada actividad con una señal táctil acordada.'],
                'evaluative' => ['Evaluar con el guía intérprete y mediante desempeños prácticos.', 'Dar tiempo adicional.'],
                'by_area' => [],
                'home' => ['Mantener en casa los mismos sistemas de comunicación usados en el colegio.'],
                'family' => ['Participar en la formación sobre el sistema de comunicación del estudiante.'],
                'accommodations' => ['extra_time_pct' => 100, 'extra_days' => 3, 'read_aloud' => true, 'large_text' => true],
            ],

            'fisica' => [
                'label' => 'Discapacidad física',
                'kind' => self::DISABILITY,
                'patterns' => ['discapacidad fisica', 'discapacidad motora', 'paralisis cerebral', 'espina bifida', 'distrofia muscular', 'hemiparesia', 'hemiplejia', 'cuadriplejia', 'paraplejia', 'amputacion', 'silla de ruedas', 'artrogriposis', 'mielomeningocele'],
                'cie10' => ['G80', 'G71', 'Q05', 'G81', 'G82'],
                'description' => 'Presenta una limitación en la movilidad, la manipulación o el control postural que afecta el desplazamiento, la escritura manual o la participación en actividades físicas. Su capacidad de aprendizaje no está necesariamente comprometida.',
                'curricular_flexibility' => false,
                'barriers' => [
                    'Espacios sin rampas, baños accesibles o mobiliario adecuado.',
                    'Actividades que exigen escribir a mano grandes cantidades o rapidez motora.',
                    'Actividades de Educación física sin alternativas.',
                ],
                'supports' => [
                    'Accesibilidad física al aula, baños y zonas comunes; mobiliario adaptado.',
                    'Engrosadores, atril, computador o tableta para escribir.',
                    'Apoyo de un compañero o de personal para desplazamientos, si lo requiere.',
                ],
                'curricular' => ['Mantener los logros del grado; ajustar las actividades que dependen de la motricidad.'],
                'didactic' => [
                    'Entregar el material impreso o digital para reducir la copia.',
                    'Permitir el uso de computador, tableta o grabadora para tomar notas.',
                    'Organizar el aula para facilitar su desplazamiento.',
                ],
                'evaluative' => [
                    'Dar tiempo adicional en actividades escritas.',
                    'Permitir respuestas orales, de selección o en computador.',
                    'En Educación física, evaluar con actividades adaptadas a su movilidad.',
                ],
                'by_area' => [
                    'EFI' => ['Adaptar los juegos y deportes (deporte adaptado) y evaluar la participación y el conocimiento de reglas.'],
                    'ART' => ['Usar materiales y herramientas adaptados a su motricidad fina.'],
                    'TEC' => ['Configurar las opciones de accesibilidad del computador (teclado en pantalla, mouse adaptado).'],
                ],
                'home' => ['Continuar los ejercicios indicados por fisioterapia o terapia ocupacional.'],
                'family' => ['Informar las indicaciones médicas y terapéuticas que deba conocer la institución.'],
                'accommodations' => ['extra_time_pct' => 50, 'extra_days' => 2, 'read_aloud' => false, 'large_text' => false],
            ],

            'psicosocial' => [
                'label' => 'Discapacidad psicosocial',
                'kind' => self::DISABILITY,
                'patterns' => ['discapacidad psicosocial', 'trastorno bipolar', 'esquizofrenia', 'psicosis', 'depresion mayor', 'trastorno depresivo', 'trastorno de ansiedad', 'ansiedad generalizada', 'trastorno obsesivo compulsivo', 'trastorno de estres postraumatico', 'mutismo selectivo'],
                'cie10' => ['F20', 'F25', 'F31', 'F32', 'F33', 'F41', 'F42', 'F43', 'F94'],
                'description' => 'Presenta una condición de salud mental que, en interacción con el entorno, puede afectar la regulación emocional, la asistencia, la concentración o la participación. Necesita un ambiente predecible, vínculos de confianza y coordinación con el tratamiento de salud.',
                'curricular_flexibility' => false,
                'barriers' => [
                    'Situaciones de exposición frente al grupo sin preparación.',
                    'Estigma o comentarios sobre su condición.',
                    'Ausencias por tratamiento sin plan para ponerse al día.',
                ],
                'supports' => [
                    'Acompañamiento de orientación escolar y un adulto de confianza en la institución.',
                    'Coordinación con la familia y los profesionales de salud tratantes.',
                    'Plan para recuperar actividades después de ausencias justificadas.',
                ],
                'curricular' => ['Mantener los logros del grado; flexibilizar las fechas cuando haya ausencias por tratamiento.'],
                'didactic' => [
                    'Anticipar actividades que impliquen exposición y ofrecer alternativas (exponer al docente o en grupo pequeño).',
                    'Permitir pausas breves acordadas cuando se sienta desbordado.',
                    'Mantener un trato respetuoso y confidencial sobre su condición.',
                ],
                'evaluative' => [
                    'Dar tiempo adicional y la posibilidad de presentar evaluaciones en un espacio tranquilo.',
                    'Reprogramar evaluaciones después de crisis o ausencias justificadas.',
                ],
                'by_area' => [],
                'home' => ['Mantener rutinas de sueño, alimentación y estudio.', 'Cumplir el tratamiento indicado por los profesionales de salud.'],
                'family' => ['Mantener comunicación con orientación escolar sobre cambios en el estado de ánimo o el tratamiento.'],
                'accommodations' => ['extra_time_pct' => 25, 'extra_days' => 2, 'read_aloud' => false, 'large_text' => false],
            ],

            'habla' => [
                'label' => 'Trastorno permanente de voz y habla',
                'kind' => self::DISABILITY,
                'patterns' => ['trastorno del habla', 'trastorno del lenguaje', 'trastorno de la comunicacion', 'tartamudez', 'disfemia', 'disartria', 'apraxia del habla', 'disfasia'],
                'cie10' => ['F80', 'F98.5', 'R47'],
                'description' => 'Presenta dificultades en la producción del habla o en el uso del lenguaje oral que afectan la comunicación con los demás. Su comprensión puede estar conservada.',
                'curricular_flexibility' => false,
                'barriers' => ['Exposiciones orales cronometradas.', 'Interrupciones o burlas cuando habla.', 'Evaluaciones solo orales.'],
                'supports' => ['Tiempo para expresarse sin interrupciones.', 'Apoyos de comunicación alternativa (tarjetas, escritura, tableta) si los necesita.', 'Coordinación con fonoaudiología.'],
                'curricular' => ['Mantener los logros del grado.'],
                'didactic' => ['Esperar a que termine de hablar, sin completar sus frases.', 'Permitir responder por escrito o con apoyos visuales.', 'Promover un ambiente de respeto en el grupo.'],
                'evaluative' => ['Permitir exposiciones grabadas, por escrito o frente al docente.', 'Valorar el contenido por encima de la fluidez.'],
                'by_area' => ['ING' => ['Valorar la producción oral sin penalizar la fluidez; priorizar la comprensión.']],
                'home' => ['Realizar los ejercicios indicados por fonoaudiología.'],
                'family' => ['Asistir a las terapias de fonoaudiología.'],
                'accommodations' => ['extra_time_pct' => 25, 'extra_days' => 1, 'read_aloud' => false, 'large_text' => false],
            ],

            'talentos' => [
                'label' => 'Capacidades o talentos excepcionales',
                'kind' => self::DISABILITY,
                'patterns' => ['capacidades excepcionales', 'talento excepcional', 'talentos excepcionales', 'superdotacion', 'superdotado', 'altas capacidades', 'doble excepcionalidad'],
                'cie10' => [],
                'description' => 'Presenta un potencial o desempeño muy superior al esperado para su edad en una o varias áreas. Necesita retos de mayor complejidad, profundización y acompañamiento socioemocional.',
                'curricular_flexibility' => false,
                'barriers' => ['Actividades repetitivas por debajo de su nivel.', 'Falta de espacios de profundización.', 'Aislamiento o presión social.'],
                'supports' => ['Actividades de profundización y proyectos en sus áreas de interés.', 'Participación en semilleros, olimpiadas o grupos de investigación.', 'Acompañamiento de orientación en lo socioemocional.'],
                'curricular' => ['Enriquecer los logros del grado con contenidos de mayor complejidad en sus áreas de talento.'],
                'didactic' => ['Proponer retos, preguntas abiertas y proyectos de investigación.', 'Permitir avanzar a su ritmo cuando domine un tema.', 'Asignar roles de liderazgo en el trabajo colaborativo.'],
                'evaluative' => ['Incluir preguntas de mayor nivel de complejidad y valorar la creatividad.', 'Evaluar con proyectos de profundización.'],
                'by_area' => [],
                'home' => ['Fomentar la lectura y las actividades de su interés.'],
                'family' => ['Apoyar su participación en actividades de profundización.'],
                'accommodations' => ['extra_time_pct' => 0, 'extra_days' => 0, 'read_aloud' => false, 'large_text' => false],
            ],
        ];
    }

    /** Compromisos que asume la institución en el acta de acuerdo, para cualquier perfil. */
    public const INSTITUTION_COMMITMENTS = [
        'Aplicar en todas las asignaturas los ajustes razonables definidos en este PIAR.',
        'Hacer seguimiento al avance del estudiante al cierre de cada periodo e informarlo a la familia.',
        'Revisar y actualizar el PIAR al menos una vez al año o cuando cambie la situación del estudiante.',
        'Garantizar la confidencialidad de la información de salud del estudiante (Ley 1581 de 2012).',
    ];

    /** Compromisos de la familia comunes a todos los perfiles. */
    public const FAMILY_COMMITMENTS = [
        'Asistir a las reuniones de seguimiento convocadas por la institución.',
        'Entregar a la institución los soportes de salud y terapias actualizados.',
        'Acompañar las actividades en casa definidas en este PIAR.',
    ];

    public const STUDENT_COMMITMENTS = [
        'Participar en las actividades de clase y pedir ayuda cuando la necesite.',
        'Usar los apoyos acordados (materiales, tiempos, herramientas).',
    ];
}
