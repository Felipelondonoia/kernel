<?php

namespace App\Services\Analytics;

use App\Models\AcademicGroup;
use App\Models\AssessmentPeriod;
use App\Models\GradingScale;
use Illuminate\Support\Collection;

/**
 * Consolidado para la comisión de evaluación y promoción: estudiantes × asignaturas de un grupo, con la nota
 * de un corte o la definitiva. Con la definitiva aplica la regla institucional de promoción.
 */
class CommissionService
{
    public const STATUS = [
        'promoted' => 'Promovido',
        'pending' => 'Pendiente de nivelación',
        'not_promoted' => 'No promovido',
    ];

    public function __construct(private readonly ScoreMatrix $matrix, private readonly AnalyticsRules $rules) {}

    /** @return array<string, mixed> */
    public function consolidated(AnalyticsScope $scope, int $groupId, ?AssessmentPeriod $corte): array
    {
        abort_unless($scope->canSeeGroup($groupId), 403, 'No tiene acceso a este grupo.');
        $group = AcademicGroup::with(['level', 'homeroomTeacher.person'])->where('academic_period_id', $scope->period->id)->findOrFail($groupId);
        $cortes = $scope->cortes();
        $rows = $this->matrix->build($scope->withGroup($groupId), $cortes);
        if (! $scope->all) {
            // Quien no dirige el grupo solo ve sus asignaturas en él.
            $rows = in_array($groupId, $scope->homeroomGroupIds, true) ? $rows : $rows->whereIn('offering_id', $scope->offeringIds)->values();
        }
        $scale = GradingScale::defaultFor($scope->institutionId);
        $calc = $this->matrix->calculator($scope->institutionId);
        $passing = (float) $scale->passing_score;
        $failYear = (int) $this->rules->for($scope->institutionId)['fail_year_subjects'];
        $final = $corte === null;
        $yearComplete = $cortes->every(fn ($c) => $c->isClosed());
        $pick = fn (array $r) => $final ? $r['final'] : $r['scores'][$corte->id];

        $subjects = $rows->unique('offering_id')->sortBy('subject')->map(fn ($r) => ['offering_id' => $r['offering_id'], 'name' => $r['subject'], 'teacher' => $r['teacher']])->values();
        $students = $rows->groupBy('student_id')->map(function (Collection $set) use ($pick, $passing, $failYear, $final, $calc) {
            $first = $set->first();
            $scores = $set->mapWithKeys(fn ($r) => [$r['offering_id'] => $pick($r)])->all();
            $values = collect($scores)->filter(fn ($v) => $v !== null);
            $failing = $values->filter(fn ($v) => $v < $passing)->count();
            $status = $final ? ($failing === 0 ? 'promoted' : ($failing >= $failYear ? 'not_promoted' : 'pending')) : null;

            return [
                'student_id' => $first['student_id'], 'student' => $first['sort'], 'code' => $first['student_code'],
                'scores' => $scores, 'average' => $values->isEmpty() ? null : $calc->round($values->avg()),
                'failing' => $failing, 'status' => $status, 'status_label' => $status ? self::STATUS[$status] : null,
            ];
        })->sortBy('student')->values();

        // Puesto por promedio (empates comparten puesto).
        $ranked = $students->pluck('average')->filter(fn ($v) => $v !== null)->sortDesc()->values();
        $students = $students->map(fn ($s) => [...$s, 'rank' => $s['average'] === null ? null : $ranked->search(fn ($v) => $v <= $s['average']) + 1]);

        $bySubject = $subjects->map(function ($sub) use ($students, $passing) {
            $v = $students->map(fn ($s) => $s['scores'][$sub['offering_id']] ?? null)->filter(fn ($x) => $x !== null);

            return ['offering_id' => $sub['offering_id'], 'average' => $v->isEmpty() ? null : round($v->avg(), 2), 'failing' => $v->filter(fn ($x) => $x < $passing)->count()];
        })->values();

        return [
            'group' => ['id' => $group->id, 'code' => $group->code, 'name' => $group->name, 'level' => $group->level?->name, 'homeroom_teacher' => $group->homeroomTeacher?->person?->full_name],
            'academic_period' => ['id' => $scope->period->id, 'name' => $scope->period->name],
            'assessment_period' => $corte ? ['id' => $corte->id, 'name' => $corte->name, 'status' => $corte->status] : null,
            'final' => $final,
            'projection' => $final ? ! $yearComplete : ! $corte->isClosed(),
            'partial_view' => ! $scope->all && ! in_array($groupId, $scope->homeroomGroupIds, true),
            'rule' => ['fail_year_subjects' => $failYear, 'passing_score' => $passing],
            'subjects' => $subjects,
            'students' => $students,
            'by_subject' => $bySubject,
            'summary' => [
                'students' => $students->count(),
                'with_failing' => $students->where('failing', '>', 0)->count(),
                'promoted' => $final ? $students->where('status', 'promoted')->count() : null,
                'pending' => $final ? $students->where('status', 'pending')->count() : null,
                'not_promoted' => $final ? $students->where('status', 'not_promoted')->count() : null,
            ],
            'scale' => ['passing_score' => $passing, 'decimals' => (int) $scale->decimals],
        ];
    }
}
