<?php

namespace App\Services\Resources;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicLevel;
use App\Models\Assessment;
use App\Models\BankQuestion;
use App\Models\Subject;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Evaluation\EvaluationGuard;
use App\Services\Evaluation\QuizService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Banco de preguntas compartido: los mismos tipos de las pruebas en línea de Evaluar
 * (selección múltiple, verdadero o falso y respuesta corta), reutilizables entre docentes.
 */
class QuestionBankService
{
    public function __construct(
        private readonly ResourceService $resources,
        private readonly QuizService $quizzes,
        private readonly EvaluationGuard $guard,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $f */
    public function list(User $user, array $f): array
    {
        abort_unless($user->can('resources.use'), 403);
        $scope = $f['scope'] ?? 'all';
        $q = BankQuestion::with(['subject:id,name', 'level:id,name', 'owner:id,name']);
        if ($scope === 'removed') {
            abort_unless($user->can('resources.curate'), 403);
            $q->where('institution_id', $user->institution_id)->whereNotNull('removed_at');
        } else {
            $this->resources->scopeVisible($q, $user);
        }
        if ($scope === 'mine') {
            $q->where('owner_id', $user->id);
        }
        if ($s = trim((string) ($f['search'] ?? ''))) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
            $q->where(fn ($w) => $w->where('prompt', 'like', $like)->orWhere('topic', 'like', $like));
        }
        foreach (['subject_id' => 'subject_id', 'level_id' => 'academic_level_id', 'type' => 'type', 'difficulty' => 'difficulty'] as $param => $col) {
            if (! empty($f[$param])) {
                $q->where($col, $f[$param]);
            }
        }
        $page = $q->orderByDesc('uses')->latest('id')->paginate(30);

        return [
            'rows' => $page->getCollection()->map(fn (BankQuestion $b) => $this->row($b, $user))->values(),
            'total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(),
            'topics' => BankQuestion::where('institution_id', $user->institution_id)->whereNull('removed_at')->whereNotNull('topic')
                ->distinct()->orderBy('topic')->limit(200)->pluck('topic'),
        ];
    }

    public function row(BankQuestion $b, User $user): array
    {
        $mine = $b->owner_id === $user->id;

        return [
            'id' => $b->id, 'type' => $b->type, 'type_label' => BankQuestion::TYPES[$b->type] ?? $b->type, 'prompt' => $b->prompt,
            'options' => $b->options, 'accepted_answers' => $b->accepted_answers, 'points' => $b->points,
            'topic' => $b->topic, 'difficulty' => $b->difficulty, 'difficulty_label' => BankQuestion::DIFFICULTY[$b->difficulty] ?? $b->difficulty,
            'visibility' => $b->visibility, 'subject' => $b->subject ? ['id' => $b->subject->id, 'name' => $b->subject->name] : null,
            'level' => $b->level ? ['id' => $b->level->id, 'name' => $b->level->name] : null,
            'owner' => $b->owner?->name, 'is_mine' => $mine, 'uses' => $b->uses,
            'removed' => $b->removed_at ? ['at' => $b->removed_at->toIso8601String(), 'reason' => $b->removed_reason] : null,
            'can' => ['edit' => $mine, 'curate' => $user->can('resources.curate') && $b->visibility !== 'private'],
        ];
    }

    /** @param array<string, mixed> $data */
    public function create(User $user, array $data): BankQuestion
    {
        abort_unless($user->can('resources.use'), 403);
        $attrs = $this->attributes($user, $data);
        $this->assertUnique($user, $attrs['fingerprint']);
        $b = BankQuestion::create([...$attrs, 'institution_id' => $user->institution_id, 'owner_id' => $user->id]);
        $this->audit->log('bank_question.created', $b, [], ['type' => $b->type]);

        return $b;
    }

    /** @param array<string, mixed> $data */
    public function update(User $user, BankQuestion $b, array $data): BankQuestion
    {
        $this->resources->assertOwner($user, $b);
        $attrs = $this->attributes($user, $data);
        $this->assertUnique($user, $attrs['fingerprint'], $b->id);
        $b->fill($attrs)->save();
        $this->audit->log('bank_question.updated', $b);

        return $b;
    }

    public function delete(User $user, BankQuestion $b): void
    {
        $this->resources->assertOwner($user, $b);
        $b->delete();
        $this->audit->log('bank_question.deleted', null, [], ['id' => $b->id]);
    }

    /**
     * Devuelve las preguntas elegidas en el formato del editor de pruebas y suma un uso a cada una.
     *
     * @param  int[]  $ids
     */
    public function pick(User $user, array $ids): Collection
    {
        abort_unless($user->can('resources.use') && $user->can('evaluation.manage'), 403);
        $q = BankQuestion::whereIn('id', $ids);
        $this->resources->scopeVisible($q, $user);
        $found = $q->get()->keyBy('id');
        if ($found->count() !== count(array_unique($ids))) {
            throw new BusinessRuleException('Alguna de las preguntas ya no está disponible.', 'question_unavailable');
        }
        BankQuestion::whereIn('id', $found->keys())->where('owner_id', '!=', $user->id)->increment('uses');
        $this->audit->log('bank_question.used', null, [], ['ids' => $found->keys()->all()]);

        return collect($ids)->unique()->map(fn ($id) => $found[$id])->map(fn (BankQuestion $b) => [
            'type' => $b->type, 'prompt' => $b->prompt, 'options' => $b->options, 'accepted_answers' => $b->accepted_answers, 'points' => $b->points,
        ])->values();
    }

    /** Guarda en el banco las preguntas de una prueba de Evaluar del docente; omite las que ya tenía. */
    public function importFromQuiz(User $user, Assessment $assessment, string $visibility, ?string $topic, string $difficulty): array
    {
        abort_unless($user->can('resources.use'), 403);
        $assessment->loadMissing(['offering.group', 'quiz.questions']);
        $this->guard->assertManage($user, $assessment->offering);
        $questions = $assessment->quiz?->questions ?? collect();
        if ($questions->isEmpty()) {
            throw new BusinessRuleException('La prueba no tiene preguntas guardadas.', 'no_questions');
        }
        $subject = Subject::find($assessment->offering->subject_id);
        $added = 0;
        DB::transaction(function () use ($user, $questions, $subject, $assessment, $visibility, $topic, $difficulty, &$added) {
            foreach ($questions as $qq) {
                $fp = BankQuestion::fingerprintOf($qq->type, $qq->prompt, $qq->options, $qq->accepted_answers);
                if (BankQuestion::where('owner_id', $user->id)->where('fingerprint', $fp)->exists()) {
                    continue;
                }
                BankQuestion::create([
                    'institution_id' => $user->institution_id, 'owner_id' => $user->id, 'subject_id' => $subject?->id, 'knowledge_area_id' => $subject?->knowledge_area_id,
                    'academic_level_id' => $assessment->offering->group?->academic_level_id, 'type' => $qq->type, 'prompt' => $qq->prompt,
                    'options' => $qq->options, 'accepted_answers' => $qq->accepted_answers, 'points' => $qq->points,
                    'topic' => $topic ? trim($topic) : null, 'difficulty' => $difficulty, 'visibility' => $visibility, 'fingerprint' => $fp,
                ]);
                $added++;
            }
        });
        $this->audit->log('bank_question.imported', $assessment, [], ['added' => $added]);

        return ['added' => $added, 'skipped' => $questions->count() - $added];
    }

    /** @param array<string, mixed> $data */
    private function attributes(User $user, array $data): array
    {
        [$q] = $this->quizzes->normalizeQuestions([$data]);
        $subject = ! empty($data['subject_id']) ? Subject::where('institution_id', $user->institution_id)->find($data['subject_id']) : null;
        if (! empty($data['subject_id']) && ! $subject) {
            throw new BusinessRuleException('Elija una asignatura válida.', 'invalid_subject');
        }
        $level = $data['academic_level_id'] ?? null;
        if ($level && ! AcademicLevel::whereKey($level)->whereHas('program', fn ($p) => $p->where('institution_id', $user->institution_id))->exists()) {
            throw new BusinessRuleException('Elija un grado válido.', 'invalid_level');
        }

        return [
            ...$q, 'subject_id' => $subject?->id, 'knowledge_area_id' => $subject?->knowledge_area_id, 'academic_level_id' => $level ?: null,
            'topic' => ! empty($data['topic']) ? trim($data['topic']) : null, 'difficulty' => $data['difficulty'] ?? 'medium',
            'visibility' => $data['visibility'] ?? 'institution',
            'fingerprint' => BankQuestion::fingerprintOf($q['type'], $q['prompt'], $q['options'], $q['accepted_answers']),
        ];
    }

    private function assertUnique(User $user, string $fp, ?int $except = null): void
    {
        if (BankQuestion::where('owner_id', $user->id)->where('fingerprint', $fp)->when($except, fn ($q) => $q->whereKeyNot($except))->exists()) {
            throw new BusinessRuleException('Ya tiene esta misma pregunta en el banco.', 'duplicate_question');
        }
    }
}
