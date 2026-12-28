<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\AcademicPeriod;
use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\GradingScale;
use App\Models\Institution;
use App\Models\LessonPlan;
use App\Models\LessonPlanEvent;
use App\Models\LessonPlanUnit;
use App\Models\Role;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Planeaciones ficticias: cortes 1 a 3 aprobados; en el corte 4 hay planes en todos los estados para que
 * coordinación tenga qué revisar y la docente demo vea un plan devuelto, uno en borrador y uno por crear.
 * Crea cuentas docente.{id}@sige.test para los docentes titulares que no tenían usuario.
 */
class DemoPlanningSeeder extends Seeder
{
    /** Por asignatura: competencia, estándar, DBA, criterio, evidencias, metodología y temas (3 por corte). */
    private const SUBJECTS = [
        'Matemáticas' => ['Formula y resuelve problemas en contextos cotidianos usando el razonamiento numérico y algebraico.', 'Pensamiento numérico y sistemas numéricos; pensamiento variacional.', 'Interpreta y utiliza números racionales en sus diferentes representaciones.',
            'Plantea estrategias, justifica procedimientos y verifica sus resultados.', 'Talleres resueltos, prueba escrita y explicación oral de un procedimiento.', 'Resolución de problemas en parejas y socialización en el tablero.',
            ['Números enteros', 'Operaciones con fracciones', 'Proporcionalidad', 'Ecuaciones lineales', 'Figuras planas y área', 'Estadística básica', 'Porcentajes', 'Plano cartesiano', 'Volumen', 'Probabilidad', 'Funciones', 'Repaso general']],
        'Lengua castellana' => ['Comprende, interpreta y produce textos con sentido, coherencia y adecuación al contexto.', 'Comprensión e interpretación textual; producción textual; literatura.', 'Reconoce la intención comunicativa de diferentes tipos de texto.',
            'Identifica ideas principales, infiere y argumenta con evidencias del texto.', 'Fichas de lectura, texto escrito con borradores y exposición oral.', 'Lectura guiada, escritura por procesos y círculos de conversación.',
            ['El cuento', 'Comprensión lectora', 'La oración y sus partes', 'El texto argumentativo', 'La poesía', 'Ortografía y puntuación', 'El mito y la leyenda', 'Medios de comunicación', 'La exposición oral', 'La novela corta', 'El ensayo breve', 'Proyecto de lectura']],
        'Inglés' => ['Comprende y produce textos orales y escritos sencillos sobre temas familiares.', 'Escucha, lectura, escritura, monólogo y conversación (Estándares de inglés).', 'Describe personas, lugares y rutinas usando vocabulario y estructuras básicas.',
            'Usa el vocabulario y las estructuras trabajadas en situaciones comunicativas.', 'Diálogos grabados, quiz de vocabulario y escrito corto.', 'Aprendizaje basado en tareas y juegos de roles.',
            ['Greetings and introductions', 'Daily routines', 'Present simple', 'Food and health', 'Past simple', 'My town', 'Future plans', 'Comparatives', 'Hobbies', 'Travel', 'Environment', 'Final project']],
        'Ciencias naturales' => ['Explica fenómenos naturales a partir de la observación, la indagación y el uso de modelos.', 'Entorno vivo, entorno físico y ciencia, tecnología y sociedad.', 'Comprende la organización de los seres vivos y su relación con el ambiente.',
            'Formula preguntas, registra observaciones y saca conclusiones con evidencias.', 'Informe de laboratorio, modelo explicativo y prueba escrita.', 'Indagación guiada con prácticas de laboratorio.',
            ['La célula', 'Ecosistemas', 'Método científico', 'Sistemas del cuerpo humano', 'Materia y energía', 'Mezclas y separación', 'Fuerza y movimiento', 'Reproducción', 'Cuidado del agua', 'El clima', 'Nutrición', 'Feria de ciencia']],
        'Química' => ['Explica las transformaciones de la materia mediante modelos atómicos y reacciones químicas.', 'Entorno físico: procesos químicos.', 'Relaciona la estructura de los átomos con las propiedades de las sustancias.',
            'Usa el lenguaje químico y resuelve problemas de cantidades.', 'Prácticas de laboratorio, ejercicios de estequiometría y prueba escrita.', 'Laboratorio y resolución de problemas.',
            ['Modelos atómicos', 'Tabla periódica', 'Enlace químico', 'Nomenclatura', 'Reacciones químicas', 'Estequiometría', 'Gases', 'Soluciones', 'Ácidos y bases', 'Química orgánica', 'Química ambiental', 'Repaso Saber 11']],
        'Física' => ['Explica el movimiento y las interacciones a partir de modelos físicos y matemáticos.', 'Entorno físico: procesos físicos.', 'Describe el movimiento con magnitudes, gráficas y ecuaciones.',
            'Interpreta gráficas, aplica ecuaciones y explica fenómenos.', 'Informe de práctica, taller de problemas y prueba escrita.', 'Experimentación y modelación.',
            ['Magnitudes y unidades', 'Movimiento rectilíneo', 'Caída libre', 'Leyes de Newton', 'Trabajo y energía', 'Cantidad de movimiento', 'Ondas', 'Sonido', 'Óptica', 'Electricidad', 'Magnetismo', 'Repaso Saber 11']],
        'Ciencias sociales' => ['Analiza procesos históricos, geográficos y sociales y su relación con el presente.', 'Relaciones con la historia y las culturas; relaciones espaciales y ambientales; ético-políticas.', 'Comprende la diversidad cultural y territorial de Colombia.',
            'Contrasta fuentes, ubica procesos en el tiempo y en el espacio, y argumenta.', 'Línea de tiempo, mapa comentado y debate.', 'Análisis de fuentes y trabajo cooperativo.',
            ['Las culturas prehispánicas', 'Geografía de Colombia', 'La Conquista', 'La Colonia', 'La Independencia', 'Regiones naturales', 'La Constitución de 1991', 'Derechos humanos', 'Economía y territorio', 'Conflicto y paz', 'Participación ciudadana', 'Proyecto de memoria']],
        'Filosofía' => ['Reflexiona críticamente sobre preguntas fundamentales y argumenta sus posturas.', 'Competencias crítica, dialógica y creativa (Orientaciones de Filosofía).', 'Reconoce los problemas centrales de la filosofía y sus autores.',
            'Argumenta con razones, reconoce otras posturas y usa conceptos con precisión.', 'Ensayo breve, debate y mapa conceptual.', 'Diálogo socrático y lectura de fragmentos.',
            ['¿Qué es filosofía?', 'Los presocráticos', 'Sócrates y Platón', 'Aristóteles', 'Ética', 'Conocimiento', 'Lógica', 'Filosofía política', 'Estética', 'Existencialismo', 'Filosofía latinoamericana', 'Ensayo final']],
        'Educación física' => ['Desarrolla habilidades motrices y hábitos de vida saludable a través del juego y el deporte.', 'Competencia motriz, expresiva corporal y axiológica corporal.', 'Mejora sus capacidades físicas y reconoce su cuerpo.',
            'Participa, mejora su desempeño y respeta las reglas y a sus compañeros.', 'Pruebas físicas, participación en clase y planilla de autoevaluación.', 'Juego dirigido y circuitos.',
            ['Capacidades físicas', 'Atletismo', 'Juegos predeportivos', 'Baloncesto', 'Voleibol', 'Fútbol de salón', 'Expresión corporal', 'Danza', 'Juegos tradicionales', 'Gimnasia', 'Hábitos saludables', 'Festival deportivo']],
        'Educación artística' => ['Expresa ideas y emociones mediante lenguajes artísticos y aprecia las manifestaciones culturales.', 'Sensibilidad, apreciación estética y comunicación (Orientaciones de Educación Artística).', 'Explora técnicas plásticas, musicales y escénicas.',
            'Experimenta técnicas, cuida su proceso y comunica una intención.', 'Portafolio de obras, muestra y bitácora.', 'Taller creativo.',
            ['Elementos del dibujo', 'El color', 'Técnicas mixtas', 'Ritmo y percusión', 'Teatro', 'Arte colombiano', 'Escultura', 'Fotografía', 'Música tradicional', 'Diseño', 'Muralismo', 'Muestra artística']],
        'Tecnología e informática' => ['Solucionan problemas con tecnología de forma creativa, ética y responsable.', 'Naturaleza y evolución de la tecnología; solución de problemas; tecnología y sociedad.', 'Usa herramientas digitales para crear y comunicar.',
            'Diseña, prueba y mejora soluciones; usa las herramientas con responsabilidad.', 'Proyecto práctico, documento digital y prueba de uso.', 'Aprendizaje basado en proyectos.',
            ['Herramientas y máquinas', 'Procesador de texto', 'Hoja de cálculo', 'Pensamiento computacional', 'Programación por bloques', 'Ciudadanía digital', 'Presentaciones', 'Electricidad básica', 'Robótica', 'Diseño 3D', 'Seguridad en internet', 'Proyecto tecnológico']],
        'Ética y valores' => ['Construye relaciones basadas en el respeto, la responsabilidad y el cuidado de sí y de los demás.', 'Competencias ciudadanas: convivencia y paz; participación; pluralidad.', 'Reconoce sus emociones y las de los demás y resuelve conflictos de forma pacífica.',
            'Reflexiona sobre sus actos, dialoga y asume compromisos.', 'Diario reflexivo, dramatizado y proyecto de aula.', 'Dilemas morales y trabajo en grupo.',
            ['Autoconocimiento', 'Emociones', 'El respeto', 'Resolución de conflictos', 'Proyecto de vida', 'Responsabilidad', 'Diversidad', 'Solidaridad', 'Cuidado del ambiente', 'Uso de redes', 'Liderazgo', 'Compromisos']],
        'Educación religiosa' => ['Reconoce el hecho religioso y su aporte a la construcción de valores y de sentido.', 'Saber comprender, dar razón de la fe, integrar fe y vida, aplicar a la realidad.', 'Identifica el valor de la dignidad humana en distintas tradiciones.',
            'Comprende, compara y relaciona con su vida.', 'Mapa conceptual, reflexión escrita y socialización.', 'Lectura de textos y diálogo.',
            ['La persona', 'La familia', 'La comunidad', 'Valores', 'Tradiciones religiosas', 'Celebraciones', 'Dignidad humana', 'El servicio', 'La paz', 'El perdón', 'El sentido de la vida', 'Reflexión final']],
    ];

    private const LEVELS = [
        'Bajo' => 'No alcanza los aprendizajes básicos del periodo y requiere plan de apoyo y acompañamiento.',
        'Básico' => 'Alcanza los aprendizajes mínimos con apoyo; presenta dificultades en algunos criterios.',
        'Alto' => 'Alcanza los aprendizajes del periodo con autonomía y aplica lo aprendido.',
        'Superior' => 'Supera los aprendizajes esperados, propone y explica con argumentos propios.',
    ];

    public function run(): void
    {
        $institution = Institution::where('code', 'SIGE-DEMO')->first() ?? Institution::first();
        $period = AcademicPeriod::currentFor($institution->id);
        if (! $period) {
            return;
        }
        $cortes = AssessmentPeriod::where('academic_period_id', $period->id)->orderBy('sequence')->get();
        $this->teacherAccounts($institution->id);
        $coord = User::role(RoleName::AcademicCoordinator->value)->where('institution_id', $institution->id)->first();
        $teacherUsers = User::whereNotNull('person_id')->pluck('id', 'person_id');
        $scaleLevels = GradingScale::defaultFor($institution->id)->levels->pluck('name');
        $demoTeacher = User::where('email', 'docente@sige.test')->value('person_id');
        $offerings = SubjectOffering::with(['subject', 'group', 'leadAssignment.teacher'])->where('academic_period_id', $period->id)
            ->where('status', 'active')->whereNotNull('academic_group_id')->orderBy('id')->get();

        DB::transaction(function () use ($offerings, $cortes, $coord, $teacherUsers, $scaleLevels, $demoTeacher) {
            foreach ($offerings as $o) {
                $data = self::SUBJECTS[$o->subject->name] ?? self::SUBJECTS['Ética y valores'];
                $personId = $o->leadAssignment?->teacher?->person_id;
                $author = $teacherUsers[$personId] ?? null;
                $demoRank = $personId === $demoTeacher ? $offerings->filter(fn ($x) => $x->leadAssignment?->teacher?->person_id === $demoTeacher && $x->subject_id === $o->subject_id)->values()->search(fn ($x) => $x->id === $o->id) : null;
                if ($author === null) {
                    continue; // Sin docente titular no hay quién planee.
                }
                foreach ($cortes as $c) {
                    $status = $c->isClosed() ? 'approved' : $this->openStatus($o, $demoRank);
                    if ($status !== 'none') {
                        $this->plan($o, $c, $data, $status, $author, $coord, $scaleLevels->all());
                    }
                }
            }
        });
    }

    /** Cuentas para los docentes titulares que aún no tienen usuario: planear requiere ingresar a la plataforma. */
    private function teacherAccounts(int $institutionId): void
    {
        $roleId = Role::where('name', RoleName::Teacher->value)->value('id');
        $hash = Hash::make(config('app.seed_demo_password') ?: Str::password(16, symbols: false));
        $existing = User::whereNotNull('person_id')->pluck('person_id')->flip();
        $teachers = Teacher::with('person')->where('institution_id', $institutionId)->whereHas('assignments', fn ($a) => $a->where('role', 'lead')->where('status', 'active'))
            ->orderBy('id')->get()->reject(fn ($t) => isset($existing[$t->person_id]));
        foreach ($teachers as $t) {
            $user = User::forceCreate([
                'institution_id' => $institutionId, 'person_id' => $t->person_id, 'name' => $t->person->full_name,
                'email' => "docente.{$t->id}@sige.test", 'password' => $hash, 'is_active' => true, 'must_change_password' => false, 'email_verified_at' => now(),
            ]);
            DB::table('model_has_roles')->insert(['role_id' => $roleId, 'model_type' => $user->getMorphClass(), 'model_id' => $user->id]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Estado del plan en el corte abierto. La docente demo: Lengua 601 devuelto, 701 enviado, 901 borrador, 1001 sin plan. */
    private function openStatus(SubjectOffering $o, int|false|null $demoRank): string
    {
        if ($demoRank !== null && $demoRank !== false && $o->subject->name === 'Lengua castellana') {
            return ['returned', 'submitted', 'draft', 'none'][$demoRank] ?? 'approved';
        }
        if ($demoRank !== null && $demoRank !== false) {
            return 'approved';
        }

        return match ($o->id % 10) {
            0, 1 => 'none',
            2, 3 => 'draft',
            4, 5, 6 => 'submitted',
            default => 'approved',
        };
    }

    private function plan(SubjectOffering $o, AssessmentPeriod $c, array $data, string $status, ?int $author, ?User $coord, array $levels): void
    {
        [$competency, $standard, $dba, $criteria, $evidences, $method, $topics] = $data;
        $start = CarbonImmutable::parse($c->starts_on);
        $end = CarbonImmutable::parse($c->ends_on);
        $created = $start->subDays(5)->setTime(16, 0);
        $submitted = $start->addDays(4)->setTime(18, 30);
        $reviewed = $start->addDays(8)->setTime(10, 15);
        $incomplete = $status === 'draft';

        $plan = LessonPlan::create([
            'institution_id' => $o->institution_id, 'subject_offering_id' => $o->id, 'assessment_period_id' => $c->id, 'status' => $status,
            'competencies' => $competency, 'standards' => $standard, 'dba' => $dba, 'criteria' => $criteria,
            'evidences' => $incomplete ? null : $evidences, 'methodology' => $method,
            'resources' => 'Guías de trabajo, tablero, material impreso y sala de informática.',
            'performance_levels' => collect($levels)->mapWithKeys(fn ($n) => [$n => $incomplete && $n !== 'Bajo' ? '' : (self::LEVELS[$n] ?? '')])->all(),
            'submitted_at' => in_array($status, ['submitted', 'approved', 'returned'], true) ? $submitted : null,
            'reviewed_at' => in_array($status, ['approved', 'returned'], true) ? $reviewed : null,
            'reviewed_by' => in_array($status, ['approved', 'returned'], true) ? $coord?->id : null,
            'review_comment' => $status === 'returned' ? 'Los criterios están bien. Precise las evidencias de la unidad 2 y revise que las fechas de las actividades coincidan con las semanas de cada unidad.' : null,
            'created_by' => $author, 'updated_by' => $author,
        ]);
        $plan->forceFill(['created_at' => $created, 'updated_at' => match ($status) {
            'draft' => $start->addDays(6)->setTime(17, 40),
            'submitted' => $submitted,
            default => $reviewed,
        }])->saveQuietly();

        // Tres unidades que reparten las semanas del corte.
        $days = $start->diffInDays($end);
        $base = ($c->sequence - 1) * 3;
        $units = [];
        for ($i = 0; $i < 3; $i++) {
            $from = $start->addDays((int) floor($days * $i / 3));
            $to = $i === 2 ? $end : $start->addDays((int) floor($days * ($i + 1) / 3) - 1);
            $units[] = LessonPlanUnit::create(['lesson_plan_id' => $plan->id, 'title' => $topics[($base + $i) % count($topics)],
                'topics' => 'Conceptos clave, ejemplos guiados, práctica y retroalimentación.', 'starts_on' => $from, 'ends_on' => $to, 'position' => $i]);
        }
        foreach (Assessment::where('subject_offering_id', $o->id)->where('assessment_period_id', $c->id)->whereNotNull('due_date')->get() as $a) {
            $unit = collect($units)->first(fn ($u) => $a->due_date->between($u->starts_on, $u->ends_on)) ?? end($units);
            $a->forceFill(['lesson_plan_unit_id' => $unit->id])->saveQuietly();
        }

        $events = [['created', $author, null, $created]];
        if ($plan->submitted_at) {
            $events[] = ['submitted', $author, null, $submitted];
        }
        if ($status === 'approved') {
            $events[] = ['approved', $coord?->id, null, $reviewed];
        }
        if ($status === 'returned') {
            $events[] = ['returned', $coord?->id, $plan->review_comment, $reviewed];
        }
        foreach ($events as [$action, $user, $comment, $at]) {
            LessonPlanEvent::create(['lesson_plan_id' => $plan->id, 'action' => $action, 'user_id' => $user, 'comment' => $comment, 'created_at' => $at]);
        }
    }
}
