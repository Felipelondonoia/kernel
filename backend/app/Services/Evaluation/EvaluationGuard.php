<?php

namespace App\Services\Evaluation;

use App\Models\Assessment;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\Grading\GradebookService;
use App\Support\InstitutionContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;

/** Reglas de acceso de Evaluar: el docente titular gestiona; directivos consultan; el estudiante solo lo suyo. */
class EvaluationGuard
{
    public const TZ = 'America/Bogota';

    public function __construct(private readonly GradebookService $gradebook) {}

    public function canManage(User $user, SubjectOffering $offering): bool
    {
        return $user->can('evaluation.manage') && InstitutionContext::sameInstitution($user, $offering->institution_id)
            && $this->gradebook->isLeadTeacher($user, $offering);
    }

    public function assertManage(User $user, SubjectOffering $offering): void
    {
        if (! $this->canManage($user, $offering)) {
            throw new AuthorizationException('Solo el docente titular de la asignatura puede gestionar su evaluación.');
        }
    }

    public function canView(User $user, SubjectOffering $offering): bool
    {
        return $this->canManage($user, $offering)
            || (InstitutionContext::sameInstitution($user, $offering->institution_id) && $user->canAny(['evaluation.view', 'grades.view']));
    }

    public function assertView(User $user, SubjectOffering $offering): void
    {
        if (! $this->canView($user, $offering)) {
            throw new AuthorizationException('No tiene acceso a la evaluación de esta asignatura.');
        }
    }

    public function studentOf(User $user): ?Student
    {
        return $user->can('evaluation.submit') && $user->person_id ? Student::where('person_id', $user->person_id)->first() : null;
    }

    /** Inscripción activa del estudiante (usuario) en la asignatura de la actividad. */
    public function studentSse(User $user, Assessment $assessment): StudentSubjectEnrollment
    {
        $student = $this->studentOf($user);
        $sse = $student ? StudentSubjectEnrollment::where('subject_offering_id', $assessment->subject_offering_id)->where('status', 'active')
            ->whereHas('enrollment', fn ($q) => $q->where('student_id', $student->id)->where('status', 'enrolled'))->first() : null;
        if ($sse === null) {
            throw new AuthorizationException('Esta actividad no es de una de sus asignaturas.');
        }

        return $sse;
    }

    /** Hoy en la zona horaria del colegio (las fechas de entrega vencen al final del día). */
    public function today(): string
    {
        return Carbon::now(self::TZ)->toDateString();
    }
}
