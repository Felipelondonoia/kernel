<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\Grade;
use App\Models\GradeHistory;
use App\Models\GradeHomologation;
use App\Models\GradingScale;
use App\Models\Institution;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Recovery;
use App\Models\Role;
use App\Models\Rubric;
use App\Models\RubricScore;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\Submission;
use App\Models\User;
use App\Services\Evaluation\QuizService;
use App\Services\Evaluation\RubricService;
use App\Services\Grading\GradebookService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Datos ficticios de Evaluar:
 * - Cuentas estudiante.{id}@sige.test para presentar pruebas y entregar trabajos.
 * - Lengua castellana 601 (docente y estudiante demo), cuarto corte: la «Evaluación de periodo» es una prueba en línea
 *   publicada y sin presentar; la «Autoevaluación» recibe entregas (22, sin revisar) y se califica con rúbrica.
 * - Lengua castellana 701: la misma prueba ya presentada por 24 estudiantes y entregas revisadas con rúbrica.
 * - Recuperaciones del tercer corte (pendientes y calificadas) y un estudiante de 1101 con el primer corte homologado.
 */
class DemoEvaluationSeeder extends Seeder
{
    private const QUESTIONS = [
        ['type' => 'single', 'prompt' => 'En un cuento, el conflicto es…', 'points' => 1, 'options' => [
            ['text' => 'El problema que enfrenta el personaje', 'correct' => true], ['text' => 'El lugar donde ocurre la historia', 'correct' => false],
            ['text' => 'La enseñanza final', 'correct' => false], ['text' => 'El nombre del autor', 'correct' => false]]],
        ['type' => 'single', 'prompt' => '¿Qué tipo de texto busca convencer al lector con argumentos?', 'points' => 1, 'options' => [
            ['text' => 'Argumentativo', 'correct' => true], ['text' => 'Narrativo', 'correct' => false], ['text' => 'Descriptivo', 'correct' => false], ['text' => 'Instructivo', 'correct' => false]]],
        ['type' => 'single', 'prompt' => 'En «El viento susurraba entre los árboles», la figura literaria es…', 'points' => 1, 'options' => [
            ['text' => 'Personificación', 'correct' => true], ['text' => 'Hipérbole', 'correct' => false], ['text' => 'Comparación', 'correct' => false], ['text' => 'Onomatopeya', 'correct' => false]]],
        ['type' => 'true_false', 'prompt' => 'Un texto expositivo presenta información de manera objetiva.', 'points' => 1, 'options' => [['text' => 'Verdadero', 'correct' => true], ['text' => 'Falso', 'correct' => false]]],
        ['type' => 'true_false', 'prompt' => 'La moraleja es propia de las fábulas.', 'points' => 1, 'options' => [['text' => 'Verdadero', 'correct' => true], ['text' => 'Falso', 'correct' => false]]],
        ['type' => 'true_false', 'prompt' => 'En una noticia, el titular va al final del texto.', 'points' => 1, 'options' => [['text' => 'Verdadero', 'correct' => false], ['text' => 'Falso', 'correct' => true]]],
        ['type' => 'short', 'prompt' => '¿Cómo se llama quien cuenta la historia en un relato?', 'points' => 1, 'accepted_answers' => ['narrador', 'narradora', 'el narrador', 'la narradora']],
        ['type' => 'short', 'prompt' => 'Escriba un sinónimo de «alegre».', 'points' => 1, 'accepted_answers' => ['feliz', 'contento', 'contenta', 'dichoso', 'dichosa', 'jubiloso']],
    ];

    private const RUBRIC = [
        'title' => 'Autoevaluación del periodo', 'description' => 'Componente ser: responsabilidad, participación y convivencia.',
        'criteria' => [
            ['title' => 'Responsabilidad con tareas y materiales', 'weight' => 40, 'descriptors' => [
                'Casi nunca entrega a tiempo ni trae los materiales.', 'Entrega algunas tareas; a veces olvida los materiales.',
                'Entrega a tiempo la mayoría de tareas y trae sus materiales.', 'Siempre entrega a tiempo, con calidad, y trae sus materiales.']],
            ['title' => 'Participación en clase', 'weight' => 30, 'descriptors' => [
                'No participa aunque se le invite.', 'Participa cuando se le pide.', 'Participa por iniciativa propia con aportes pertinentes.',
                'Lidera discusiones y ayuda a sus compañeros a participar.']],
            ['title' => 'Respeto y convivencia', 'weight' => 30, 'descriptors' => [
                'Interrumpe con frecuencia y le cuesta respetar acuerdos.', 'Respeta los acuerdos con recordatorios.',
                'Respeta los acuerdos y escucha a los demás.', 'Es ejemplo de respeto y promueve la buena convivencia.']],
        ],
    ];

    private const REFLECTIONS = [
        'Este periodo mejoré en la lectura de cuentos y entregué casi todas las tareas. Me falta participar más en clase porque me da pena hablar.',
        'Me esforcé en el proyecto de lectura y aprendí a identificar la idea principal. Debo organizar mejor el tiempo para no entregar tarde.',
        'Considero que cumplí con los trabajos y respeté a mis compañeros. Quiero mejorar mi ortografía y leer más libros en casa.',
        'Participé en las discusiones y ayudé a mi grupo en la exposición. A veces olvidé el cuaderno y eso me afectó.',
        'Aprendí a escribir textos argumentativos con introducción y conclusión. Me comprometo a revisar mis borradores antes de entregarlos.',
        'Siento que avancé en comprensión lectora. Tuve dificultades con las figuras literarias, pero las repasé con las guías.',
    ];

    private const FEEDBACK = [
        'Buena reflexión. Coincido en que tu participación puede crecer: te propongo intervenir una vez por clase.',
        'Reconozco tu esfuerzo en el proyecto. Revisemos juntos un plan para organizar las entregas.',
        'Muy buen balance del periodo. Sigue leyendo en casa; tu ortografía ha mejorado.',
        'Gracias por tu honestidad. Lleva una lista de materiales para no olvidar el cuaderno.',
    ];

    public function run(): void
    {
        mt_srand(20261);
        $institution = Institution::query()->firstOrFail();
        $this->studentAccounts($institution->id);
        Storage::disk('local')->deleteDirectory('submissions');

        $teacherUser = User::where('email', 'docente@sige.test')->firstOrFail();
        $teacher = $teacherUser->teacherProfile();
        $offerings = SubjectOffering::with('group')->whereHas('subject', fn ($q) => $q->where('code', 'LEN'))
            ->whereHas('leadAssignment', fn ($q) => $q->where('teacher_id', $teacher->id))->get()->keyBy(fn ($o) => $o->group->code);
        $academicPeriodId = $offerings->first()->academic_period_id;
        $corte4 = AssessmentPeriod::where('academic_period_id', $academicPeriodId)->where('sequence', 4)->firstOrFail();

        // 601: prueba publicada sin presentar y entregas por revisar.
        if ($o = $offerings['601'] ?? null) {
            [$exam, $self] = $this->activities($o, $corte4);
            $this->quiz($exam, attempts: 0);
            $this->submissionsFor($self, $teacherUser, count: 22, reviewed: 0, skipFirst: true);
        }
        // 701: prueba presentada y entregas revisadas con rúbrica.
        if ($o = $offerings['701'] ?? null) {
            [$exam, $self] = $this->activities($o, $corte4);
            $this->quiz($exam, attempts: 24);
            $this->submissionsFor($self, $teacherUser, count: 26, reviewed: 18, skipFirst: false);
        }

        $this->recoveries($institution->id, $academicPeriodId);
        $this->homologation($institution->id, $corte4->academic_period_id);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return array{0: Assessment, 1: Assessment} «Evaluación de periodo» y «Autoevaluación» del corte. */
    private function activities(SubjectOffering $o, AssessmentPeriod $corte): array
    {
        $acts = Assessment::where('subject_offering_id', $o->id)->where('assessment_period_id', $corte->id)->get();
        $exam = $acts->firstWhere('title', 'Evaluación de periodo');
        $self = $acts->firstWhere('title', 'Autoevaluación');
        $exam->update(['description' => 'Prueba en línea de comprensión lectora y tipologías textuales. Tiene 30 minutos para responderla.']);
        $self->update(['accepts_submissions' => true, 'description' => 'Escriba su autoevaluación del periodo: qué aprendió, qué le costó y a qué se compromete. Puede adjuntar un archivo.']);

        return [$exam, $self];
    }

    private function quiz(Assessment $exam, int $attempts): void
    {
        $quiz = Quiz::create(['assessment_id' => $exam->id, 'instructions' => 'Lea con atención. Las preguntas y opciones aparecen en orden aleatorio. Al terminar, pulse «Enviar prueba».',
            'time_limit_minutes' => 30, 'opens_at' => Carbon::parse('2026-11-16 07:00', 'America/Bogota'), 'closes_at' => Carbon::parse('2027-01-29 23:59', 'America/Bogota'),
            'shuffle_questions' => true, 'shuffle_options' => true, 'show_results' => true, 'published_at' => Carbon::parse('2026-11-13 18:00', 'America/Bogota')]);
        foreach (self::QUESTIONS as $i => $q) {
            $quiz->questions()->create([...$q, 'accepted_answers' => $q['accepted_answers'] ?? null, 'options' => $q['options'] ?? null, 'position' => $i]);
        }
        $quiz->load('questions', 'assessment');
        if ($attempts === 0) {
            return;
        }
        $service = app(QuizService::class);
        $wrongShort = ['narrativo', 'el autor', 'triste', 'personaje'];
        foreach ($this->students($exam->subject_offering_id)->take($attempts) as $n => $sse) {
            $skill = 0.45 + mt_rand(0, 50) / 100;
            $answers = [];
            foreach ($quiz->questions as $q) {
                $right = mt_rand(0, 100) / 100 < $skill;
                $answers[$q->id] = match ($q->type) {
                    'single' => $right ? collect($q->options)->search(fn ($o) => $o['correct']) : collect($q->options)->keys()->reject(fn ($k) => $q->options[$k]['correct'])->random(),
                    'true_false' => $right ? $q->options[0]['correct'] : ! $q->options[0]['correct'],
                    default => $right ? $q->accepted_answers[0] : $wrongShort[array_rand($wrongShort)],
                };
            }
            // Dos respuestas cortas casi correctas que el docente debe revisar.
            if ($n < 2) {
                $answers[$quiz->questions->last()->id] = $n === 0 ? 'muy contento' : 'alegría';
            }
            $start = Carbon::parse('2026-11-17 07:10', 'America/Bogota')->addDays($n % 6)->addMinutes($n * 3);
            $order = $quiz->questions->pluck('id')->shuffle()->values()->all();
            $opts = $quiz->questions->where('type', 'single')->mapWithKeys(fn ($q) => [$q->id => collect(array_keys($q->options))->shuffle()->values()->all()])->all();
            $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'student_subject_enrollment_id' => $sse->id, 'layout' => ['questions' => $order, 'options' => (object) $opts],
                'answers' => $answers, 'status' => 'in_progress', 'started_at' => $start, 'deadline_at' => null]);
            $attempt->setRelation('quiz', $quiz);
            $service->finalize($attempt);
            $attempt->update(['submitted_at' => $start->copy()->addMinutes(12 + mt_rand(0, 16)), 'deadline_at' => $start->copy()->addMinutes(30)]);
        }
    }

    private function submissionsFor(Assessment $self, User $teacherUser, int $count, int $reviewed, bool $skipFirst): void
    {
        $rubric = Rubric::create(['institution_id' => $self->institution_id, 'assessment_id' => $self->id, 'owner_id' => $teacherUser->id,
            'title' => self::RUBRIC['title'], 'description' => self::RUBRIC['description'], 'levels' => app(RubricService::class)->defaultLevels($self->institution_id)]);
        foreach (self::RUBRIC['criteria'] as $i => $c) {
            $rubric->criteria()->create([...$c, 'position' => $i]);
        }
        $rubric->load('criteria');
        $students = $this->students($self->subject_offering_id);
        // El estudiante demo (primero por código) queda sin entregar para probar la entrega.
        $pool = $skipFirst ? $students->reject(fn ($s) => $s->enrollment->student_id === Student::orderBy('id')->value('id'))->values() : $students;
        $due = Carbon::parse($self->due_date->toDateString().' 23:59', 'America/Bogota');
        foreach ($pool->take($count) as $n => $sse) {
            $late = $n % 6 === 5;
            $at = $late ? $due->copy()->addDays(1 + $n % 3)->setTime(19, 20) : $due->copy()->subDays(1 + $n % 4)->setTime(15 + $n % 5, 10 + $n);
            $sub = new Submission(['assessment_id' => $self->id, 'student_subject_enrollment_id' => $sse->id, 'body' => self::REFLECTIONS[$n % count(self::REFLECTIONS)],
                'submitted_at' => $at, 'is_late' => $late, 'versions' => 1 + ($n % 7 === 3 ? 1 : 0)]);
            if ($n % 7 === 1) {
                $path = "submissions/{$self->id}/{$sse->id}/".Str::uuid().'.pdf';
                $pdf = Pdf::loadHTML('<h2>Autoevaluación del periodo</h2><p>'.e(self::REFLECTIONS[$n % count(self::REFLECTIONS)]).'</p>')->output();
                Storage::disk('local')->put($path, $pdf);
                $sub->fill(['file_path' => $path, 'file_name' => 'autoevaluacion.pdf', 'file_mime' => 'application/pdf', 'file_size' => strlen($pdf)]);
            }
            if ($n < $reviewed) {
                $levels = [];
                foreach ($rubric->criteria as $c) {
                    $levels[$c->id] = min(3, max(0, 2 + mt_rand(-1, 1) + ($n % 4 === 0 ? 1 : 0)));
                }
                $score = app(RubricService::class)->compute($rubric, $levels);
                foreach ($levels as $cid => $idx) {
                    RubricScore::create(['rubric_criterion_id' => $cid, 'student_subject_enrollment_id' => $sse->id, 'level_index' => $idx, 'recorded_by' => $teacherUser->id]);
                }
                $grade = Grade::updateOrCreate(['assessment_id' => $self->id, 'student_subject_enrollment_id' => $sse->id], ['score' => $score, 'recorded_by' => $teacherUser->id]);
                GradeHistory::create(['grade_id' => $grade->id, 'old_score' => null, 'new_score' => $score, 'changed_by' => $teacherUser->id]);
                $sub->fill(['feedback' => self::FEEDBACK[$n % count(self::FEEDBACK)], 'feedback_by' => $teacherUser->id, 'feedback_at' => $at->copy()->addDays(2)]);
            }
            $sub->save();
        }
    }

    /** Recuperaciones del tercer corte (cerrado): cerca de la mitad de los estudiantes con desempeño bajo. */
    private function recoveries(int $institutionId, int $academicPeriodId): void
    {
        $corte3 = AssessmentPeriod::where('academic_period_id', $academicPeriodId)->where('sequence', 3)->first();
        if (! $corte3 || ! $corte3->isClosed()) {
            return;
        }
        $scale = GradingScale::defaultFor($institutionId);
        $calc = app(GradebookService::class)->calculator($institutionId);
        $assessments = Assessment::where('assessment_period_id', $corte3->id)->get()->groupBy('subject_offering_id');
        $grades = Grade::whereIn('assessment_id', $assessments->flatten()->pluck('id'))->get()->groupBy('student_subject_enrollment_id');
        $sses = StudentSubjectEnrollment::with('offering.leadAssignment.teacher')->where('status', 'active')->whereIn('subject_offering_id', $assessments->keys())->orderBy('id')->get();
        $users = User::whereNotNull('person_id')->pluck('id', 'person_id');
        $i = 0;
        foreach ($sses as $sse) {
            $weights = ($assessments[$sse->subject_offering_id] ?? collect())->pluck('weight', 'id')->map(fn ($w) => (float) $w)->all();
            $r = $calc->periodScore($weights, ($grades[$sse->id] ?? collect())->pluck('score', 'assessment_id')->all());
            if ($r['score'] === null || $r['score'] >= $scale->passing_score) {
                continue;
            }
            $i++;
            if ($i % 2 === 0) {
                continue; // sin recuperación asignada aún
            }
            $author = $users[$sse->offering->leadAssignment?->teacher?->person_id] ?? null;
            $graded = $i % 3 !== 0;
            $score = $graded ? round(2.4 + mt_rand(0, 22) / 10, 1) : null;
            Recovery::create([
                'institution_id' => $institutionId, 'student_subject_enrollment_id' => $sse->id, 'assessment_period_id' => $corte3->id,
                'original_score' => $r['score'], 'activity' => 'Taller de refuerzo con los temas del tercer periodo y sustentación oral de 10 minutos.',
                'due_date' => '2026-09-25', 'score' => $score, 'result_score' => $graded ? max($r['score'], min($score, $scale->recovery_cap ?? $score)) : null,
                'status' => $graded ? 'graded' : 'pending', 'created_by' => $author, 'graded_by' => $graded ? $author : null,
                'graded_at' => $graded ? Carbon::parse('2026-09-28 16:00', 'America/Bogota') : null,
                'created_at' => Carbon::parse('2026-09-15 10:00', 'America/Bogota'), 'updated_at' => Carbon::parse('2026-09-28 16:00', 'America/Bogota'),
            ]);
        }
    }

    /** Un estudiante de 1101 llegó trasladado en el segundo corte: el primero queda homologado. */
    private function homologation(int $institutionId, int $academicPeriodId): void
    {
        $corte1 = AssessmentPeriod::where('academic_period_id', $academicPeriodId)->where('sequence', 1)->first();
        $student = Student::whereHas('enrollments', fn ($q) => $q->where('status', 'enrolled')->whereHas('group', fn ($g) => $g->where('code', '1101')))
            ->whereNotIn('id', DB::table('grade_change_requests')->join('student_subject_enrollments as sse', 'sse.id', '=', 'grade_change_requests.student_subject_enrollment_id')
                ->join('enrollments', 'enrollments.id', '=', 'sse.enrollment_id')->pluck('enrollments.student_id'))
            ->orderByDesc('id')->first();
        if (! $corte1 || ! $student) {
            return;
        }
        $coord = User::role(RoleName::AcademicCoordinator->value)->value('id');
        $sses = StudentSubjectEnrollment::whereHas('enrollment', fn ($q) => $q->where('student_id', $student->id)->where('status', 'enrolled'))->where('status', 'active')->get();
        $gradeIds = Grade::whereIn('student_subject_enrollment_id', $sses->pluck('id'))
            ->whereIn('assessment_id', Assessment::where('assessment_period_id', $corte1->id)->pluck('id'))->pluck('id');
        DB::transaction(function () use ($gradeIds, $sses, $corte1, $institutionId, $coord) {
            GradeHistory::whereIn('grade_id', $gradeIds)->delete();
            Grade::whereIn('id', $gradeIds)->delete();
            foreach ($sses as $n => $sse) {
                GradeHomologation::create(['institution_id' => $institutionId, 'student_subject_enrollment_id' => $sse->id, 'assessment_period_id' => $corte1->id,
                    'score' => round(3.4 + (($n * 7) % 14) / 10, 1), 'origin_institution' => 'Institución Educativa Ficticia La Esperanza (Pereira)',
                    'support' => 'Certificado de calificaciones No. 2026-0418', 'recorded_by' => $coord,
                    'created_at' => Carbon::parse('2026-04-20 09:00', 'America/Bogota'), 'updated_at' => Carbon::parse('2026-04-20 09:00', 'America/Bogota')]);
            }
        });
    }

    private function students(int $offeringId)
    {
        return StudentSubjectEnrollment::with('enrollment.student')->where('subject_offering_id', $offeringId)->where('status', 'active')->get()
            ->sortBy(fn ($s) => $s->enrollment->student_id)->values();
    }

    private function studentAccounts(int $institutionId): void
    {
        $roleId = Role::where('name', RoleName::Student->value)->value('id');
        $hash = Hash::make(config('app.seed_demo_password') ?: Str::password(16, symbols: false));
        $existing = User::whereNotNull('person_id')->pluck('person_id')->flip();
        $students = Student::with('person')->whereHas('enrollments', fn ($q) => $q->where('status', 'enrolled'))->orderBy('id')->get()
            ->reject(fn ($s) => isset($existing[$s->person_id]));
        $now = now();
        DB::transaction(function () use ($students, $institutionId, $hash, $now, $roleId) {
            foreach ($students as $s) {
                $user = User::forceCreate(['institution_id' => $institutionId, 'person_id' => $s->person_id, 'name' => $s->person->full_name,
                    'email' => "estudiante.{$s->id}@sige.test", 'password' => $hash, 'is_active' => true, 'must_change_password' => false, 'email_verified_at' => $now]);
                DB::table('model_has_roles')->insert(['role_id' => $roleId, 'model_type' => $user->getMorphClass(), 'model_id' => $user->id]);
            }
        });
    }
}
