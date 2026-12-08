<?php

namespace App\Services\Grading;

use App\Exceptions\BusinessRuleException;
use App\Models\Assessment;
use App\Models\Grade;
use App\Models\GradeChangeRequest;
use App\Models\GradeHistory;
use App\Models\StudentSubjectEnrollment;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Cambios extraordinarios de notas en cortes cerrados: el docente solicita, coordinación aprueba o rechaza. */
class GradeChangeRequestService
{
    public function __construct(
        private readonly GradebookService $gradebook,
        private readonly AuditLogger $audit,
    ) {}

    public function request(User $user, Assessment $assessment, StudentSubjectEnrollment $sse, float $score, string $reason): GradeChangeRequest
    {
        $assessment->loadMissing(['offering', 'assessmentPeriod']);
        $this->gradebook->assertCanEdit($user, $assessment->offering);
        if ($sse->subject_offering_id !== $assessment->subject_offering_id) {
            throw new BusinessRuleException('El estudiante no está inscrito en esta asignatura.');
        }
        if (! $assessment->assessmentPeriod->isClosed()) {
            throw new BusinessRuleException('El corte está abierto: modifique la nota directamente en la planilla.', 'assessment_period_open');
        }
        if ($msg = $this->gradebook->calculator($assessment->institution_id)->validationError($score)) {
            throw new BusinessRuleException($msg, 'invalid_score');
        }
        $pending = GradeChangeRequest::where('assessment_id', $assessment->id)->where('student_subject_enrollment_id', $sse->id)->where('status', 'pending')->exists();
        if ($pending) {
            throw new BusinessRuleException('Ya hay una solicitud pendiente para esta nota.', 'duplicate_request');
        }
        $current = Grade::where('assessment_id', $assessment->id)->where('student_subject_enrollment_id', $sse->id)->value('score');

        return DB::transaction(function () use ($user, $assessment, $sse, $score, $reason, $current) {
            $req = GradeChangeRequest::create([
                'institution_id' => $assessment->institution_id, 'assessment_id' => $assessment->id, 'student_subject_enrollment_id' => $sse->id,
                'current_score' => $current, 'requested_score' => $score, 'reason' => $reason, 'status' => 'pending', 'requested_by' => $user->id,
            ]);
            $this->audit->log('grade_change.requested', $req, ['score' => $current], ['score' => $score, 'reason' => $reason]);

            return $req;
        });
    }

    public function review(User $reviewer, GradeChangeRequest $req, bool $approve, ?string $notes): GradeChangeRequest
    {
        if (! $reviewer->can('grades.approve')) {
            throw new AuthorizationException('Revisar cambios de notas requiere el permiso de aprobación.');
        }
        if ($req->requested_by === $reviewer->id) {
            throw new AuthorizationException('No puede aprobar su propia solicitud.');
        }
        if ($req->status !== 'pending') {
            throw new BusinessRuleException('La solicitud ya fue revisada.', 'request_reviewed');
        }

        return DB::transaction(function () use ($reviewer, $req, $approve, $notes) {
            $req = GradeChangeRequest::whereKey($req->id)->lockForUpdate()->firstOrFail();
            if ($approve) {
                $grade = Grade::firstOrNew(['assessment_id' => $req->assessment_id, 'student_subject_enrollment_id' => $req->student_subject_enrollment_id]);
                $old = $grade->exists ? $grade->score : null;
                $grade->fill(['score' => $req->requested_score, 'recorded_by' => $reviewer->id])->save();
                GradeHistory::create([
                    'grade_id' => $grade->id, 'old_score' => $old, 'new_score' => $req->requested_score,
                    'reason' => $req->reason, 'changed_by' => $reviewer->id, 'grade_change_request_id' => $req->id,
                ]);
            }
            $req->forceFill(['status' => $approve ? 'approved' : 'rejected', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_notes' => $notes])->save();
            $this->audit->log($approve ? 'grade_change.approved' : 'grade_change.rejected', $req, ['score' => $req->current_score], ['score' => $approve ? $req->requested_score : $req->current_score, 'notes' => $notes]);

            return $req;
        });
    }
}
