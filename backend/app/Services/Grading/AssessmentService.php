<?php

namespace App\Services\Grading;

use App\Exceptions\BusinessRuleException;
use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Planning\LessonPlanService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Actividades evaluativas: sus porcentajes dentro de un corte no pueden superar el 100 %. */
class AssessmentService
{
    public const FIELDS = ['title', 'description', 'accepts_submissions', 'category', 'weight', 'due_date', 'lesson_plan_unit_id'];

    public function __construct(
        private readonly GradebookService $gradebook,
        private readonly AuditLogger $audit,
        private readonly LessonPlanService $plans,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(User $user, SubjectOffering $offering, AssessmentPeriod $period, array $data): Assessment
    {
        $this->gradebook->assertCanEdit($user, $offering);
        $this->gradebook->assertSamePeriod($offering, $period);
        $this->gradebook->assertOpen($offering, $period);
        $this->plans->assertUnitFits(isset($data['lesson_plan_unit_id']) ? (int) $data['lesson_plan_unit_id'] : null, $offering->id, $period->id);

        return DB::transaction(function () use ($user, $offering, $period, $data) {
            SubjectOffering::whereKey($offering->id)->lockForUpdate()->first();
            $this->assertWeightFits($offering->id, $period->id, (float) $data['weight']);
            $assessment = Assessment::create([
                ...Arr::only($data, self::FIELDS),
                'institution_id' => $offering->institution_id, 'subject_offering_id' => $offering->id,
                'assessment_period_id' => $period->id, 'created_by' => $user->id,
                'position' => (int) Assessment::where('subject_offering_id', $offering->id)->where('assessment_period_id', $period->id)->max('position') + 1,
            ]);
            $this->audit->log('assessment.created', $assessment, [], Arr::only($assessment->getAttributes(), self::FIELDS));

            return $assessment;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $user, Assessment $assessment, array $data): Assessment
    {
        $assessment->loadMissing(['offering', 'assessmentPeriod']);
        $this->gradebook->assertCanEdit($user, $assessment->offering);
        $this->gradebook->assertOpen($assessment->offering, $assessment->assessmentPeriod);
        if (array_key_exists('lesson_plan_unit_id', $data)) {
            $this->plans->assertUnitFits($data['lesson_plan_unit_id'] !== null ? (int) $data['lesson_plan_unit_id'] : null, $assessment->subject_offering_id, $assessment->assessment_period_id);
        }

        if (! empty($data['accepts_submissions']) && ! $assessment->accepts_submissions && $assessment->quiz()->exists()) {
            throw new BusinessRuleException('La actividad es una prueba en línea; elimine la prueba para recibir entregas de archivos.', 'quiz_conflict');
        }

        return DB::transaction(function () use ($assessment, $data) {
            SubjectOffering::whereKey($assessment->subject_offering_id)->lockForUpdate()->first();
            if (isset($data['weight'])) {
                $this->assertWeightFits($assessment->subject_offering_id, $assessment->assessment_period_id, (float) $data['weight'], $assessment->id);
            }
            $old = Arr::only($assessment->getAttributes(), self::FIELDS);
            $assessment->fill(Arr::only($data, self::FIELDS))->save();
            $changes = Arr::except($assessment->getChanges(), ['updated_at']);
            if ($changes) {
                $this->audit->log('assessment.updated', $assessment, Arr::only($old, array_keys($changes)), $changes);
            }

            return $assessment;
        });
    }

    public function delete(User $user, Assessment $assessment): void
    {
        $assessment->loadMissing(['offering', 'assessmentPeriod']);
        $this->gradebook->assertCanEdit($user, $assessment->offering);
        $this->gradebook->assertOpen($assessment->offering, $assessment->assessmentPeriod);
        $graded = $assessment->grades()->whereNotNull('score')->count();
        if ($graded > 0) {
            throw new BusinessRuleException("La actividad tiene {$graded} notas registradas. Bórrelas antes de eliminarla, o ajuste su porcentaje.", 'assessment_has_grades');
        }
        if ($assessment->submissions()->exists() || $assessment->quiz?->attempts()->exists()) {
            throw new BusinessRuleException('Hay estudiantes que ya entregaron o presentaron esta actividad; no se puede eliminar.', 'assessment_has_work');
        }
        DB::transaction(function () use ($assessment) {
            $assessment->delete();
            $this->audit->log('assessment.deleted', $assessment, Arr::only($assessment->getAttributes(), self::FIELDS), []);
        });
    }

    private function assertWeightFits(int $offeringId, int $periodId, float $weight, ?int $ignoreId = null): void
    {
        $others = (float) Assessment::where('subject_offering_id', $offeringId)->where('assessment_period_id', $periodId)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->sum('weight');
        if ($others + $weight > 100.001) {
            $free = max(0, 100 - $others);
            throw new BusinessRuleException(sprintf('Los porcentajes del corte superarían el 100 %%: ya hay %s %% asignado; disponible %s %%.', $this->fmt($others), $this->fmt($free)), 'weights_exceed');
        }
    }

    private function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
    }
}
