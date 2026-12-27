<?php

namespace App\Services\Evaluation;

use App\Exceptions\BusinessRuleException;
use App\Models\Assessment;
use App\Models\Grade;
use App\Models\GradingScale;
use App\Models\Rubric;
use App\Models\RubricCriterion;
use App\Models\RubricScore;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Grading\GradebookService;
use App\Support\InstitutionContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rúbricas: criterios con peso relativo × niveles con su nota. Calificar es elegir un nivel por criterio;
 * la nota (promedio ponderado de los niveles) pasa a la planilla con su historial.
 */
class RubricService
{
    public function __construct(
        private readonly EvaluationGuard $guard,
        private readonly GradebookService $gradebook,
        private readonly AuditLogger $audit,
    ) {}

    /** Niveles sugeridos a partir de la escala: punto medio de cada nivel y la nota máxima para el más alto. */
    public function defaultLevels(int $institutionId): array
    {
        $scale = GradingScale::defaultFor($institutionId);
        $calc = $this->gradebook->calculator($institutionId);
        $levels = $scale->levels->sortBy('min_score')->values();

        return $levels->map(fn ($l, $i) => ['name' => $l->name, 'score' => $i === $levels->count() - 1 ? (float) $l->max_score : $calc->round(((float) $l->min_score + (float) $l->max_score) / 2)])->all();
    }

    public function info(Rubric $r): array
    {
        $r->loadMissing('criteria');

        return [
            'id' => $r->id, 'title' => $r->title, 'description' => $r->description, 'levels' => $r->levels,
            'criteria' => $r->criteria->map(fn (RubricCriterion $c) => ['id' => $c->id, 'title' => $c->title, 'weight' => $c->weight, 'descriptors' => $c->descriptors])->values(),
            'updated_at' => $r->updated_at?->toIso8601String(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function library(User $user): array
    {
        return Rubric::with('criteria')->where('owner_id', $user->id)->whereNull('assessment_id')->orderBy('title')->get()
            ->map(fn ($r) => $this->info($r))->values()->all();
    }

    /** @param array<string, mixed> $data */
    public function saveLibrary(User $user, ?Rubric $rubric, array $data): Rubric
    {
        if ($rubric && ($rubric->owner_id !== $user->id || $rubric->assessment_id !== null)) {
            throw new AuthorizationException('Solo puede editar las rúbricas de su biblioteca.');
        }
        if (! $user->can('evaluation.manage')) {
            throw new AuthorizationException('No tiene permiso para crear rúbricas.');
        }
        $this->validateStructure((int) InstitutionContext::idFor($user), $data);

        return DB::transaction(function () use ($user, $rubric, $data) {
            $rubric ??= new Rubric(['institution_id' => InstitutionContext::idFor($user), 'owner_id' => $user->id]);
            $this->persist($rubric, $data);
            $this->audit->log($rubric->wasRecentlyCreated ? 'rubric.created' : 'rubric.updated', $rubric, [], ['title' => $rubric->title]);

            return $rubric;
        });
    }

    public function deleteLibrary(User $user, Rubric $rubric): void
    {
        if ($rubric->owner_id !== $user->id || $rubric->assessment_id !== null) {
            throw new AuthorizationException('Solo puede eliminar las rúbricas de su biblioteca.');
        }
        $rubric->delete();
        $this->audit->log('rubric.deleted', $rubric, ['title' => $rubric->title], []);
    }

    /** Rúbrica de la actividad con la elección de cada estudiante y su nota actual. */
    public function forAssessment(User $user, Assessment $assessment): array
    {
        $assessment->loadMissing(['offering.period', 'assessmentPeriod', 'rubric.criteria']);
        $this->guard->assertView($user, $assessment->offering);
        $rubric = $assessment->rubric;
        $students = $this->gradebook->students($assessment->offering);
        $scores = $rubric ? RubricScore::whereIn('rubric_criterion_id', $rubric->criteria->pluck('id'))->get()->groupBy('student_subject_enrollment_id') : collect();
        $grades = Grade::where('assessment_id', $assessment->id)->pluck('score', 'student_subject_enrollment_id');

        return [
            'rubric' => $rubric ? $this->info($rubric) : null,
            'default_levels' => $this->defaultLevels($assessment->institution_id),
            'scored' => $scores->isNotEmpty(),
            'students' => $students->map(fn ($sse) => [
                'sse_id' => $sse->id, 'name' => $sse->enrollment->student->person->full_name,
                'levels' => (object) ($scores[$sse->id] ?? collect())->pluck('level_index', 'rubric_criterion_id')->all(),
                'score' => isset($grades[$sse->id]) ? (float) $grades[$sse->id] : null,
            ])->values(),
        ];
    }

    /**
     * Aplica una rúbrica a la actividad: nueva, o copiada de la biblioteca (from_rubric_id).
     * Con calificaciones ya registradas solo se pueden corregir textos, no la estructura.
     *
     * @param  array<string, mixed>  $data
     */
    public function attach(User $user, Assessment $assessment, array $data): Rubric
    {
        $assessment->loadMissing(['offering.period', 'assessmentPeriod', 'rubric.criteria']);
        $this->guard->assertManage($user, $assessment->offering);
        $this->gradebook->assertOpen($assessment->offering, $assessment->assessmentPeriod);
        if (! empty($data['from_rubric_id'])) {
            $source = Rubric::with('criteria')->where('owner_id', $user->id)->whereNull('assessment_id')->find($data['from_rubric_id']);
            if (! $source) {
                throw ValidationException::withMessages(['from_rubric_id' => ['La rúbrica no está en su biblioteca.']]);
            }
            $data = ['title' => $source->title, 'description' => $source->description, 'levels' => $source->levels,
                'criteria' => $source->criteria->map(fn ($c) => ['title' => $c->title, 'weight' => $c->weight, 'descriptors' => $c->descriptors])->all()];
        }
        $this->validateStructure($assessment->institution_id, $data);
        $current = $assessment->rubric;
        if ($current && $this->isScored($current) && ! $this->sameStructure($current, $data)) {
            throw new BusinessRuleException('La rúbrica ya tiene estudiantes calificados: puede corregir los textos, pero no cambiar criterios, pesos ni niveles.', 'rubric_in_use');
        }

        return DB::transaction(function () use ($user, $assessment, $current, $data) {
            $rubric = $current ?? new Rubric(['institution_id' => $assessment->institution_id, 'assessment_id' => $assessment->id, 'owner_id' => $user->id]);
            $this->persist($rubric, $data, keepIds: $current !== null && $this->isScored($current));
            $this->audit->log('rubric.attached', $assessment, [], ['rubric' => $rubric->title]);

            return $rubric;
        });
    }

    public function detach(User $user, Assessment $assessment): void
    {
        $assessment->loadMissing(['offering', 'rubric.criteria']);
        $this->guard->assertManage($user, $assessment->offering);
        if (! $assessment->rubric) {
            return;
        }
        if ($this->isScored($assessment->rubric)) {
            throw new BusinessRuleException('La rúbrica ya tiene estudiantes calificados; no se puede quitar.', 'rubric_in_use');
        }
        $assessment->rubric->delete();
        $this->audit->log('rubric.detached', $assessment, [], []);
    }

    /** Guarda la rúbrica de una actividad en la biblioteca del docente para reutilizarla. */
    public function saveToLibrary(User $user, Assessment $assessment): Rubric
    {
        $assessment->loadMissing(['offering', 'rubric.criteria']);
        $this->guard->assertManage($user, $assessment->offering);
        $src = $assessment->rubric ?? throw new BusinessRuleException('La actividad no tiene rúbrica.', 'rubric_missing');
        $copy = new Rubric(['institution_id' => $src->institution_id, 'owner_id' => $user->id]);
        $this->persist($copy, ['title' => $src->title, 'description' => $src->description, 'levels' => $src->levels,
            'criteria' => $src->criteria->map(fn ($c) => ['title' => $c->title, 'weight' => $c->weight, 'descriptors' => $c->descriptors])->all()]);

        return $copy;
    }

    /**
     * Califica a un estudiante con la rúbrica: un nivel por criterio. Devuelve la nota calculada.
     *
     * @param  array<int|string, int>  $levels  criterion_id => índice del nivel
     */
    public function score(User $user, Assessment $assessment, int $sseId, array $levels): float
    {
        $assessment->loadMissing(['offering.period', 'assessmentPeriod', 'rubric.criteria']);
        $rubric = $assessment->rubric ?? throw new BusinessRuleException('La actividad no tiene rúbrica.', 'rubric_missing');
        $this->guard->assertManage($user, $assessment->offering);
        $count = count($rubric->levels);
        foreach ($rubric->criteria as $c) {
            $idx = $levels[$c->id] ?? $levels[(string) $c->id] ?? null;
            if (! is_int($idx) || $idx < 0 || $idx >= $count) {
                throw ValidationException::withMessages(["levels.{$c->id}" => ["Elija un nivel para «{$c->title}»."]]);
            }
        }
        $score = $this->compute($rubric, $levels);
        // La planilla valida docente titular, corte abierto, inscripción y homologación.
        $this->gradebook->save($user, $assessment->offering, $assessment->assessmentPeriod, [['assessment_id' => $assessment->id, 'student_subject_enrollment_id' => $sseId, 'score' => $score]]);
        DB::transaction(function () use ($rubric, $levels, $sseId, $user) {
            foreach ($rubric->criteria as $c) {
                RubricScore::updateOrCreate(['rubric_criterion_id' => $c->id, 'student_subject_enrollment_id' => $sseId],
                    ['level_index' => (int) ($levels[$c->id] ?? $levels[(string) $c->id]), 'recorded_by' => $user->id]);
            }
        });

        return $score;
    }

    /** @param array<int|string, int> $levels */
    public function compute(Rubric $rubric, array $levels): float
    {
        $sum = 0.0;
        $weights = 0.0;
        foreach ($rubric->criteria as $c) {
            $sum += $c->weight * (float) $rubric->levels[(int) ($levels[$c->id] ?? $levels[(string) $c->id])]['score'];
            $weights += $c->weight;
        }

        return (float) $this->gradebook->calculator($rubric->institution_id)->round($sum / max($weights, 0.0001));
    }

    private function isScored(Rubric $rubric): bool
    {
        return RubricScore::whereIn('rubric_criterion_id', $rubric->criteria->pluck('id'))->exists();
    }

    /** @param array<string, mixed> $data */
    private function sameStructure(Rubric $rubric, array $data): bool
    {
        $levels = collect($data['levels'])->map(fn ($l) => round((float) $l['score'], 2))->all();
        if ($levels !== collect($rubric->levels)->map(fn ($l) => round((float) $l['score'], 2))->all() || count($data['criteria']) !== $rubric->criteria->count()) {
            return false;
        }
        foreach ($rubric->criteria->values() as $i => $c) {
            if (abs((float) $data['criteria'][$i]['weight'] - $c->weight) > 0.001) {
                return false;
            }
        }

        return true;
    }

    /** @param array<string, mixed> $data */
    private function persist(Rubric $rubric, array $data, bool $keepIds = false): void
    {
        $rubric->fill(['title' => $data['title'], 'description' => $data['description'] ?? null,
            'levels' => collect($data['levels'])->map(fn ($l) => ['name' => trim($l['name']), 'score' => (float) $l['score']])->values()->all()])->save();
        $criteria = collect($data['criteria'])->values();
        if ($keepIds) {
            foreach ($rubric->criteria->values() as $i => $c) {
                $c->update(['title' => $criteria[$i]['title'], 'descriptors' => array_values($criteria[$i]['descriptors'])]);
            }

            return;
        }
        $rubric->criteria()->delete();
        foreach ($criteria as $i => $c) {
            $rubric->criteria()->create(['title' => $c['title'], 'weight' => (float) $c['weight'], 'descriptors' => array_map(fn ($d) => $d ?? '', array_values($c['descriptors'])), 'position' => $i]);
        }
        $rubric->unsetRelation('criteria');
    }

    /** @param array<string, mixed> $data */
    private function validateStructure(int $institutionId, array $data): void
    {
        $calc = $this->gradebook->calculator($institutionId);
        $errors = [];
        $levels = array_values($data['levels'] ?? []);
        $prev = null;
        foreach ($levels as $i => $l) {
            if ($msg = $calc->validationError((float) $l['score'])) {
                $errors["levels.$i.score"] = [$msg];
            } elseif ($prev !== null && (float) $l['score'] <= $prev) {
                $errors["levels.$i.score"] = ['Cada nivel debe tener una nota mayor que el anterior.'];
            }
            $prev = (float) $l['score'];
        }
        foreach (array_values($data['criteria'] ?? []) as $i => $c) {
            if (count($c['descriptors'] ?? []) !== count($levels)) {
                $errors["criteria.$i.descriptors"] = ['Describa el criterio en cada nivel.'];
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}
