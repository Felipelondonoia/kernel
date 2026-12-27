<?php

namespace App\Services\Analytics;

use App\Enums\RoleName;
use App\Models\RiskFollowup;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use Illuminate\Support\Facades\DB;

/** Seguimiento de alertas: se guarda la acción con una copia de las causas que la motivaron. */
class FollowupService
{
    public function __construct(
        private readonly RiskService $risk,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    /** Alerta del estudiante en un corte y su historial de seguimiento (para la ficha). */
    public function forStudent(AnalyticsScope $scope, Student $student, ?int $corteId): array
    {
        abort_unless($scope->canSeeStudent($student), 403, 'No tiene acceso a las alertas de este estudiante.');
        $corte = $scope->corte($corteId);
        $eval = $corte ? $this->risk->evaluate($scope->all ? $scope : $this->widen($scope), $corte, null, $student->id) : null;
        $history = RiskFollowup::with(['author:id,name', 'assessmentPeriod:id,name'])->where('student_id', $student->id)->latest('id')->get();

        return [
            'assessment_period' => $eval['assessment_period'] ?? null,
            'assessment_periods' => $scope->cortes()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'status' => $c->status])->values(),
            'partial' => $eval['partial'] ?? false,
            'alert' => $eval['students'][0] ?? null,
            'followups' => $history->map(fn (RiskFollowup $f) => $this->info($f))->values(),
            'actions' => collect(RiskFollowup::ACTIONS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'can_followup' => $scope->user->can('analytics.followup'),
        ];
    }

    public function store(AnalyticsScope $scope, Student $student, array $data): RiskFollowup
    {
        abort_unless($scope->user->can('analytics.followup') && $scope->canSeeStudent($student), 403, 'No puede registrar seguimiento para este estudiante.');
        $corte = $scope->corte($data['assessment_period_id'] ?? null);
        $eval = $this->risk->evaluate($scope->all ? $scope : $this->widen($scope), $corte, null, $student->id)['students'][0] ?? null;

        $followup = DB::transaction(function () use ($scope, $student, $data, $corte, $eval) {
            $f = RiskFollowup::create([
                'institution_id' => $scope->institutionId, 'student_id' => $student->id, 'assessment_period_id' => $corte?->id,
                'level' => $eval['risk'] ?? 'green', 'reasons' => array_column($eval['reasons'] ?? [], 'text'),
                'action' => $data['action'], 'notes' => $data['notes'] ?? null, 'due_on' => $data['due_on'] ?? null, 'created_by' => $scope->user->id,
            ]);
            // La auditoría no guarda las notas (pueden contener información sensible).
            $this->audit->log('student.risk_followup', $student, [], ['action' => $f->action, 'level' => $f->level, 'assessment_period_id' => $f->assessment_period_id]);

            return $f;
        });

        if ($followup->action === 'remision_orientacion') {
            $this->notifications->safely(fn () => $this->notifications->notify(
                $scope->institutionId,
                User::role(RoleName::SchoolCounselor->value)->where('institution_id', $scope->institutionId)->pluck('id')->reject(fn ($id) => $id === $scope->user->id),
                'alert', 'Remisión por alerta temprana: '.$student->person->full_name,
                RiskFollowup::ACTIONS[$followup->action].' registrada por '.$scope->user->name.'.',
                '/estudiantes/'.$student->id.'?tab=alertas', $student->id,
            ));
        }

        return $followup->load(['author:id,name', 'assessmentPeriod:id,name']);
    }

    /** @return array<string, mixed> */
    public function info(RiskFollowup $f): array
    {
        return [
            'id' => $f->id, 'level' => $f->level, 'reasons' => $f->reasons, 'action' => $f->action,
            'action_label' => RiskFollowup::ACTIONS[$f->action] ?? $f->action, 'notes' => $f->notes,
            'due_on' => $f->due_on?->toDateString(), 'assessment_period' => $f->assessmentPeriod?->name,
            'by' => $f->author?->name, 'at' => $f->created_at->toIso8601String(),
        ];
    }

    /**
     * Para la alerta de un estudiante se usan todas sus asignaturas, aunque el docente solo dicte una:
     * el semáforo debe ser el mismo para todos los que lo consultan.
     */
    private function widen(AnalyticsScope $scope): AnalyticsScope
    {
        return new AnalyticsScope($scope->user, $scope->institutionId, $scope->period, false, null, $scope->homeroomGroupIds);
    }
}
