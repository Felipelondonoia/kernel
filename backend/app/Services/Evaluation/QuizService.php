<?php

namespace App\Services\Evaluation;

use App\Exceptions\BusinessRuleException;
use App\Models\Assessment;
use App\Models\Enrollment;
use App\Models\GradingScale;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Grading\GradebookService;
use App\Services\Inclusion\PiarService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pruebas en línea: selección múltiple, verdadero o falso y respuesta corta. Cada estudiante recibe su variante
 * (orden aleatorio de preguntas y opciones), con tiempo límite controlado en el servidor. Al enviar, la nota se
 * calcula sobre la escala institucional y pasa a la planilla; el docente puede revisar los puntos de cada pregunta.
 */
class QuizService
{
    /** Segundos de gracia tras el límite para que llegue el envío del navegador. */
    public const GRACE = 30;

    public function __construct(
        private readonly EvaluationGuard $guard,
        private readonly GradebookService $gradebook,
        private readonly AuditLogger $audit,
    ) {}

    // ── Docente ─────────────────────────────────────────────────────────

    public function forTeacher(User $user, Assessment $assessment): array
    {
        $assessment->loadMissing(['offering.period', 'assessmentPeriod', 'quiz.questions']);
        $this->guard->assertView($user, $assessment->offering);
        $quiz = $assessment->quiz;
        if ($quiz) {
            $this->finalizeExpired($quiz);
        }
        $attempts = $quiz ? $quiz->attempts()->get()->keyBy('student_subject_enrollment_id') : collect();
        $students = $this->gradebook->students($assessment->offering);

        return [
            'quiz' => $quiz ? $this->quizInfo($quiz, withAnswers: true) : null,
            'students' => $students->map(function ($sse) use ($attempts) {
                $a = $attempts[$sse->id] ?? null;

                return ['sse_id' => $sse->id, 'name' => $sse->enrollment->student->person->full_name,
                    'attempt' => $a ? ['id' => $a->id, 'status' => $a->status, 'score' => $a->score, 'started_at' => $a->started_at->toIso8601String(),
                        'submitted_at' => $a->submitted_at?->toIso8601String(), 'pending_review' => $this->pendingReview($a)] : null];
            })->values(),
            'counts' => ['total' => $students->count(), 'submitted' => $attempts->where('status', 'submitted')->count(), 'in_progress' => $attempts->where('status', 'in_progress')->count()],
        ];
    }

    /** @param array<string, mixed> $data */
    public function save(User $user, Assessment $assessment, array $data): Quiz
    {
        $assessment->loadMissing(['offering.period', 'assessmentPeriod', 'quiz']);
        $this->guard->assertManage($user, $assessment->offering);
        $this->gradebook->assertOpen($assessment->offering, $assessment->assessmentPeriod);
        if ($assessment->accepts_submissions) {
            throw new BusinessRuleException('La actividad recibe entregas de archivos; desactívelas para convertirla en prueba en línea.', 'quiz_conflict');
        }
        $quiz = $assessment->quiz;
        $locked = $quiz && $quiz->attempts()->exists();
        $questions = $this->normalizeQuestions($data['questions'] ?? []);
        if ($locked && $this->signature($quiz->questions()->get()) !== $this->signature(collect($questions)->map(fn ($q) => new QuizQuestion($q)))) {
            throw new BusinessRuleException('Hay estudiantes que ya presentaron la prueba: puede cambiar fechas, tiempo e instrucciones, pero no las preguntas.', 'quiz_in_use');
        }
        if (! empty($data['opens_at']) && ! empty($data['closes_at']) && $data['closes_at'] <= $data['opens_at']) {
            throw ValidationException::withMessages(['closes_at' => ['El cierre debe ser posterior a la apertura.']]);
        }

        return DB::transaction(function () use ($assessment, $quiz, $data, $questions, $locked) {
            $quiz ??= new Quiz(['assessment_id' => $assessment->id]);
            $quiz->fill([
                'instructions' => $data['instructions'] ?? null, 'time_limit_minutes' => $data['time_limit_minutes'] ?? null,
                'opens_at' => $data['opens_at'] ?? null, 'closes_at' => $data['closes_at'] ?? null,
                'shuffle_questions' => (bool) ($data['shuffle_questions'] ?? true), 'shuffle_options' => (bool) ($data['shuffle_options'] ?? true),
                'show_results' => (bool) ($data['show_results'] ?? false),
            ])->save();
            if (! $locked) {
                $quiz->questions()->delete();
                foreach ($questions as $i => $q) {
                    $quiz->questions()->create([...$q, 'position' => $i]);
                }
            }
            $this->audit->log($quiz->wasRecentlyCreated ? 'quiz.created' : 'quiz.updated', $assessment, [], ['questions' => count($questions)]);

            return $quiz->load('questions');
        });
    }

    public function publish(User $user, Assessment $assessment, bool $publish): Quiz
    {
        $assessment->loadMissing(['offering.period', 'assessmentPeriod', 'quiz.questions']);
        $this->guard->assertManage($user, $assessment->offering);
        $quiz = $assessment->quiz ?? throw new BusinessRuleException('La actividad no tiene prueba.', 'quiz_missing');
        if ($publish) {
            $this->gradebook->assertOpen($assessment->offering, $assessment->assessmentPeriod);
            if ($quiz->questions->isEmpty()) {
                throw new BusinessRuleException('Agregue al menos una pregunta antes de publicar.', 'quiz_empty');
            }
        } elseif ($quiz->attempts()->exists()) {
            throw new BusinessRuleException('Hay estudiantes que ya presentaron la prueba; no se puede despublicar.', 'quiz_in_use');
        }
        $quiz->update(['published_at' => $publish ? now() : null]);
        $this->audit->log($publish ? 'quiz.published' : 'quiz.unpublished', $assessment, [], []);

        return $quiz;
    }

    public function delete(User $user, Assessment $assessment): void
    {
        $assessment->loadMissing(['offering', 'quiz']);
        $this->guard->assertManage($user, $assessment->offering);
        if (! $assessment->quiz) {
            return;
        }
        if ($assessment->quiz->attempts()->exists()) {
            throw new BusinessRuleException('Hay estudiantes que ya presentaron la prueba; no se puede eliminar.', 'quiz_in_use');
        }
        $assessment->quiz->delete();
        $this->audit->log('quiz.deleted', $assessment, [], []);
    }

    /** Respuestas de un estudiante, para revisar o ajustar puntos (respuestas cortas). */
    public function attemptForTeacher(User $user, QuizAttempt $attempt): array
    {
        $attempt->loadMissing(['quiz.assessment.offering', 'quiz.questions', 'sse.enrollment.student.person']);
        $this->guard->assertView($user, $attempt->quiz->assessment->offering);

        return ['student' => $attempt->sse->enrollment->student->person->full_name, ...$this->attemptInfo($attempt, reveal: true)];
    }

    /** @param array<int|string, float> $points question_id => puntos */
    public function adjust(User $user, QuizAttempt $attempt, array $points): QuizAttempt
    {
        $attempt->loadMissing(['quiz.assessment.offering.period', 'quiz.assessment.assessmentPeriod', 'quiz.questions']);
        $assessment = $attempt->quiz->assessment;
        $this->guard->assertManage($user, $assessment->offering);
        if ($attempt->status !== 'submitted') {
            throw new BusinessRuleException('El estudiante aún no ha enviado la prueba.', 'attempt_open');
        }
        $current = $attempt->points ?? [];
        foreach ($attempt->quiz->questions as $q) {
            if (! array_key_exists($q->id, $points) && ! array_key_exists((string) $q->id, $points)) {
                continue;
            }
            $p = (float) ($points[$q->id] ?? $points[(string) $q->id]);
            if ($p < 0 || $p > $q->points) {
                throw ValidationException::withMessages(["points.{$q->id}" => ["Los puntos deben estar entre 0 y {$q->points}."]]);
            }
            $current[$q->id] = ['earned' => $p, 'auto' => false];
        }
        $score = $this->scoreFrom($attempt->quiz, $current);
        $this->gradebook->save($user, $assessment->offering, $assessment->assessmentPeriod, [['assessment_id' => $assessment->id, 'student_subject_enrollment_id' => $attempt->student_subject_enrollment_id, 'score' => $score]]);
        $attempt->update(['points' => $current, 'score' => $score]);
        $this->audit->log('quiz.adjusted', $attempt, [], ['score' => $score]);

        return $attempt;
    }

    // ── Estudiante ──────────────────────────────────────────────────────

    /** Estado de la prueba para el estudiante: disponible, en curso, enviada, próxima o cerrada. */
    public function forStudent(User $user, Assessment $assessment): array
    {
        $assessment->loadMissing(['offering.period', 'assessmentPeriod', 'quiz.questions']);
        $sse = $this->guard->studentSse($user, $assessment);
        $quiz = $assessment->quiz;
        if (! $quiz || ! $quiz->published_at) {
            throw new BusinessRuleException('La prueba no está publicada.', 'quiz_missing', 404);
        }
        $attempt = QuizAttempt::where('quiz_id', $quiz->id)->where('student_subject_enrollment_id', $sse->id)->first();
        if ($attempt && $attempt->status === 'in_progress' && $this->expired($attempt)) {
            $attempt = $this->finalize($attempt);
        }
        $closed = $assessment->assessmentPeriod->isClosed();
        $reveal = $attempt?->status === 'submitted' && ($quiz->show_results || $closed);

        return [
            'quiz' => $this->quizInfo($quiz, withAnswers: false),
            'state' => $attempt ? $attempt->status : ($quiz->isOpenAt(now()) && ! $closed ? 'available' : ($quiz->opens_at && $quiz->opens_at > now() ? 'upcoming' : 'closed')),
            'attempt' => $attempt ? $this->attemptInfo($attempt, reveal: $reveal) : null,
        ];
    }

    public function start(User $user, Assessment $assessment): QuizAttempt
    {
        $assessment->loadMissing(['offering.period', 'assessmentPeriod', 'quiz.questions']);
        $sse = $this->guard->studentSse($user, $assessment);
        $quiz = $assessment->quiz;
        if (! $quiz || ! $quiz->published_at) {
            throw new BusinessRuleException('La prueba no está publicada.', 'quiz_missing', 404);
        }
        $existing = QuizAttempt::where('quiz_id', $quiz->id)->where('student_subject_enrollment_id', $sse->id)->first();
        if ($existing) {
            return $existing;
        }
        if (! $quiz->isOpenAt(now()) || $assessment->assessmentPeriod->isClosed()) {
            throw new BusinessRuleException('La prueba no está disponible en este momento.', 'quiz_closed');
        }
        $questions = $quiz->questions->values();
        $order = $questions->pluck('id')->all();
        if ($quiz->shuffle_questions) {
            shuffle($order);
        }
        $options = [];
        foreach ($questions as $q) {
            if ($q->type === 'single') {
                $idx = array_keys($q->options);
                if ($quiz->shuffle_options) {
                    shuffle($idx);
                }
                $options[$q->id] = $idx;
            }
        }
        // PIAR aprobado: tiempo adicional sobre el límite (y sobre el cierre de la prueba).
        $acc = PiarService::accommodationsFor((int) Enrollment::whereKey($sse->enrollment_id)->value('student_id'));
        $extra = $quiz->time_limit_minutes && $acc ? (int) round($quiz->time_limit_minutes * $acc['extra_time_pct'] / 100) : 0;
        $deadline = $quiz->time_limit_minutes ? now()->addMinutes($quiz->time_limit_minutes + $extra) : null;
        $cap = $quiz->closes_at?->copy()->addMinutes($extra);
        if ($cap && ($deadline === null || $cap < $deadline)) {
            $deadline = $cap;
        }
        $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'student_subject_enrollment_id' => $sse->id, 'layout' => ['questions' => $order, 'options' => (object) $options],
            'answers' => [], 'status' => 'in_progress', 'started_at' => now(), 'deadline_at' => $deadline]);
        $this->audit->log('quiz.started', $attempt, [], ['assessment' => $assessment->title]);

        return $attempt;
    }

    /** @param array<int|string, mixed> $answers question_id => índice de opción (selección), true/false o texto */
    public function answer(User $user, Assessment $assessment, array $answers, bool $submit): QuizAttempt
    {
        $assessment->loadMissing(['offering.period', 'assessmentPeriod', 'quiz.questions']);
        $sse = $this->guard->studentSse($user, $assessment);
        $attempt = QuizAttempt::where('quiz_id', $assessment->quiz?->id)->where('student_subject_enrollment_id', $sse->id)->first()
            ?? throw new BusinessRuleException('Primero inicie la prueba.', 'attempt_missing');
        if ($attempt->status === 'submitted') {
            throw new BusinessRuleException('La prueba ya fue enviada.', 'attempt_submitted');
        }
        $late = $attempt->deadline_at && now()->greaterThan($attempt->deadline_at->copy()->addSeconds(self::GRACE));
        if (! $late) {
            $clean = [];
            foreach ($assessment->quiz->questions as $q) {
                $v = $answers[$q->id] ?? $answers[(string) $q->id] ?? ($attempt->answers[$q->id] ?? $attempt->answers[(string) $q->id] ?? null);
                $clean[$q->id] = match ($q->type) {
                    'single' => is_numeric($v) && isset($q->options[(int) $v]) ? (int) $v : null,
                    'true_false' => is_bool($v) ? $v : null,
                    default => is_string($v) ? mb_substr($v, 0, 300) : null,
                };
            }
            $attempt->update(['answers' => $clean]);
        }
        if ($submit || $late) {
            $attempt = $this->finalize($attempt);
        }

        return $attempt;
    }

    // ── Cálculo ─────────────────────────────────────────────────────────

    public function finalize(QuizAttempt $attempt): QuizAttempt
    {
        $attempt->loadMissing(['quiz.questions', 'quiz.assessment.offering.period', 'quiz.assessment.assessmentPeriod']);
        if ($attempt->status === 'submitted') {
            return $attempt;
        }
        $points = [];
        foreach ($attempt->quiz->questions as $q) {
            $a = $attempt->answers[$q->id] ?? $attempt->answers[(string) $q->id] ?? null;
            $points[$q->id] = ['earned' => $this->isCorrect($q, $a) ? $q->points : 0.0, 'auto' => true];
        }
        $score = $this->scoreFrom($attempt->quiz, $points);
        $submittedAt = $attempt->deadline_at && now()->greaterThan($attempt->deadline_at) ? $attempt->deadline_at : now();
        $attempt->update(['points' => $points, 'score' => $score, 'status' => 'submitted', 'submitted_at' => $submittedAt]);
        $assessment = $attempt->quiz->assessment;
        if (! $assessment->assessmentPeriod->isClosed() && ! $assessment->offering->period->isClosed()) {
            $this->gradebook->record($assessment, $attempt->student_subject_enrollment_id, $score, null, 'Prueba en línea');
        }
        $this->audit->log('quiz.submitted', $attempt, [], ['assessment' => $assessment->title, 'score' => $score]);

        return $attempt;
    }

    private function finalizeExpired(Quiz $quiz): void
    {
        foreach ($quiz->attempts()->where('status', 'in_progress')->get() as $a) {
            if ($this->expired($a)) {
                $a->setRelation('quiz', $quiz);
                $this->finalize($a);
            }
        }
    }

    private function expired(QuizAttempt $a): bool
    {
        return $a->deadline_at !== null && now()->greaterThan($a->deadline_at->copy()->addSeconds(self::GRACE));
    }

    public function isCorrect(QuizQuestion $q, mixed $answer): bool
    {
        return match ($q->type) {
            'single' => is_int($answer) && ($q->options[$answer]['correct'] ?? false) === true,
            'true_false' => is_bool($answer) && $answer === (bool) ($q->options[0]['correct'] ?? false),
            default => is_string($answer) && in_array(self::normalize($answer), array_map(self::normalize(...), $q->accepted_answers ?? []), true),
        };
    }

    public static function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return preg_replace('/\s+/', ' ', preg_replace('/[^\p{L}\p{N}\s]/u', '', $s));
    }

    /** Nota sobre la escala: mínimo + (máximo − mínimo) × proporción de puntos. */
    private function scoreFrom(Quiz $quiz, array $points): float
    {
        $total = (float) $quiz->questions->sum('points');
        $earned = (float) collect($points)->sum('earned');
        $scale = GradingScale::defaultFor($quiz->assessment->institution_id);
        $ratio = $total > 0 ? $earned / $total : 0;

        return (float) $this->gradebook->calculator($quiz->assessment->institution_id)->round($scale->min_score + ($scale->max_score - $scale->min_score) * $ratio);
    }

    private function pendingReview(QuizAttempt $a): bool
    {
        if ($a->status !== 'submitted') {
            return false;
        }
        $a->loadMissing('quiz.questions');

        return $a->quiz->questions->contains(fn ($q) => $q->type === 'short' && ($a->points[$q->id]['auto'] ?? true) && ($a->points[$q->id]['earned'] ?? 0) == 0
            && trim((string) ($a->answers[$q->id] ?? '')) !== '');
    }

    // ── Formato ─────────────────────────────────────────────────────────

    public function quizInfo(Quiz $quiz, bool $withAnswers): array
    {
        $quiz->loadMissing('questions');

        return [
            'id' => $quiz->id, 'instructions' => $quiz->instructions, 'time_limit_minutes' => $quiz->time_limit_minutes,
            'opens_at' => $quiz->opens_at?->toIso8601String(), 'closes_at' => $quiz->closes_at?->toIso8601String(),
            'shuffle_questions' => $quiz->shuffle_questions, 'shuffle_options' => $quiz->shuffle_options, 'show_results' => $quiz->show_results,
            'published_at' => $quiz->published_at?->toIso8601String(), 'questions_count' => $quiz->questions->count(),
            'total_points' => (float) $quiz->questions->sum('points'),
            'questions' => $withAnswers ? $quiz->questions->map(fn ($q) => ['id' => $q->id, 'type' => $q->type, 'prompt' => $q->prompt, 'points' => $q->points,
                'options' => $q->options, 'accepted_answers' => $q->accepted_answers])->values() : null,
        ];
    }

    /** Preguntas en el orden de la variante del estudiante; con reveal, incluye la corrección. */
    public function attemptInfo(QuizAttempt $attempt, bool $reveal): array
    {
        $attempt->loadMissing('quiz.questions');
        $byId = $attempt->quiz->questions->keyBy('id');
        $layoutOptions = (array) ($attempt->layout['options'] ?? []);
        $questions = collect($attempt->layout['questions'] ?? [])->map(fn ($id) => $byId[$id] ?? null)->filter()->values()
            ->map(function (QuizQuestion $q) use ($attempt, $layoutOptions, $reveal) {
                $answer = $attempt->answers[$q->id] ?? $attempt->answers[(string) $q->id] ?? null;
                $order = $q->type === 'single' ? ($layoutOptions[$q->id] ?? $layoutOptions[(string) $q->id] ?? array_keys($q->options)) : [];
                $row = ['id' => $q->id, 'type' => $q->type, 'prompt' => $q->prompt, 'points' => $q->points, 'answer' => $answer,
                    'options' => $q->type === 'single' ? collect($order)->map(fn ($i) => ['key' => $i, 'text' => $q->options[$i]['text'] ?? ''])->values() : null];
                if ($reveal) {
                    $row['earned'] = $attempt->points[$q->id]['earned'] ?? $attempt->points[(string) $q->id]['earned'] ?? 0;
                    $row['correct'] = match ($q->type) {
                        'single' => collect($q->options)->search(fn ($o) => $o['correct'] ?? false),
                        'true_false' => (bool) ($q->options[0]['correct'] ?? false),
                        default => $q->accepted_answers,
                    };
                }

                return $row;
            });

        return [
            'id' => $attempt->id, 'status' => $attempt->status, 'started_at' => $attempt->started_at->toIso8601String(),
            'deadline_at' => $attempt->deadline_at?->toIso8601String(), 'submitted_at' => $attempt->submitted_at?->toIso8601String(),
            'server_now' => now()->toIso8601String(),
            'score' => $reveal ? $attempt->score : null, 'answered' => collect($attempt->answers ?? [])->filter(fn ($v) => $v !== null && $v !== '')->count(),
            'questions' => $questions,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function normalizeQuestions(array $questions): array
    {
        $out = [];
        $errors = [];
        foreach (array_values($questions) as $i => $q) {
            $type = $q['type'];
            $row = ['type' => $type, 'prompt' => trim($q['prompt']), 'points' => (float) ($q['points'] ?? 1), 'options' => null, 'accepted_answers' => null];
            if ($type === 'single') {
                $opts = collect($q['options'] ?? [])->map(fn ($o) => ['text' => trim((string) ($o['text'] ?? '')), 'correct' => (bool) ($o['correct'] ?? false)])->filter(fn ($o) => $o['text'] !== '')->values();
                if ($opts->count() < 2) {
                    $errors["questions.$i.options"] = ['Escriba al menos dos opciones.'];
                } elseif ($opts->where('correct', true)->count() !== 1) {
                    $errors["questions.$i.options"] = ['Marque exactamente una opción correcta.'];
                }
                $row['options'] = $opts->all();
            } elseif ($type === 'true_false') {
                $answer = (bool) ($q['options'][0]['correct'] ?? $q['correct'] ?? false);
                $row['options'] = [['text' => 'Verdadero', 'correct' => $answer], ['text' => 'Falso', 'correct' => ! $answer]];
            } else {
                $accepted = collect($q['accepted_answers'] ?? [])->map(fn ($a) => trim((string) $a))->filter()->unique()->values();
                if ($accepted->isEmpty()) {
                    $errors["questions.$i.accepted_answers"] = ['Escriba al menos una respuesta válida.'];
                }
                $row['accepted_answers'] = $accepted->all();
            }
            $out[] = $row;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    private function signature($questions): string
    {
        return json_encode(collect($questions)->values()->map(fn ($q) => [$q->type, trim($q->prompt), round((float) $q->points, 2), $q->options, $q->accepted_answers])->all());
    }
}
