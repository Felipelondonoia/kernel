<?php

namespace App\Services\Analytics;

use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\AssessmentPeriod;
use App\Models\Student;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Support\InstitutionContext;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Qué datos puede analizar un usuario: todo el colegio (analytics.view / analytics.alerts / analytics.reports)
 * o solo sus asignaturas y los grupos que dirige (analytics.view_own).
 */
final class AnalyticsScope
{
    /**
     * @param  list<int>|null  $offeringIds  null = todas las asignaturas del año
     * @param  list<int>  $homeroomGroupIds
     */
    public function __construct(
        public readonly User $user,
        public readonly int $institutionId,
        public readonly AcademicPeriod $period,
        public readonly bool $all,
        public readonly ?array $offeringIds,
        public readonly array $homeroomGroupIds,
        public readonly ?int $levelId = null,
        public readonly ?int $groupId = null,
    ) {}

    /** @param list<string> $institutionalPermissions permisos que dan alcance de todo el colegio */
    public static function for(User $user, ?int $academicPeriodId, array $institutionalPermissions, ?int $levelId = null, ?int $groupId = null): self
    {
        $inst = InstitutionContext::idFor($user);
        $period = $academicPeriodId
            ? AcademicPeriod::where('institution_id', $inst)->findOrFail($academicPeriodId)
            : self::defaultPeriod($inst);
        abort_if($period === null, 404, 'No hay un año lectivo configurado.');

        if ($user->canAny($institutionalPermissions)) {
            return new self($user, $inst, $period, true, null, [], $levelId, $groupId);
        }
        if (! $user->can('analytics.view_own') || ($teacher = $user->teacherProfile()) === null) {
            throw new HttpException(403, 'No tiene acceso a la analítica.');
        }
        $homeroom = AcademicGroup::where('academic_period_id', $period->id)->where('homeroom_teacher_id', $teacher->id)->pluck('id')->all();
        $offerings = SubjectOffering::where('academic_period_id', $period->id)
            ->where(fn ($q) => $q->whereIn('academic_group_id', $homeroom)
                ->orWhereHas('leadAssignment', fn ($a) => $a->where('teacher_id', $teacher->id)))
            ->pluck('id')->all();

        return new self($user, $inst, $period, false, $offerings, $homeroom, $levelId, $groupId);
    }

    /** Año lectivo en curso; si aún no tiene matrículas, el más reciente que sí las tenga. */
    public static function defaultPeriod(int $institutionId): ?AcademicPeriod
    {
        $current = AcademicPeriod::currentFor($institutionId);
        if ($current && DB::table('enrollments')->where('academic_period_id', $current->id)->exists()) {
            return $current;
        }

        return AcademicPeriod::where('institution_id', $institutionId)
            ->whereExists(fn ($q) => $q->from('enrollments')->whereColumn('enrollments.academic_period_id', 'academic_periods.id'))
            ->orderByDesc('starts_on')->first() ?? $current;
    }

    /** Cortes del año. */
    public function cortes()
    {
        return AssessmentPeriod::where('academic_period_id', $this->period->id)->orderBy('sequence')->get();
    }

    /** Corte pedido o, por defecto, el último que ya empezó. */
    public function corte(?int $id): ?AssessmentPeriod
    {
        $cortes = $this->cortes();
        if ($id) {
            return $cortes->firstWhere('id', $id) ?? abort(404, 'El corte no pertenece al año lectivo.');
        }
        $today = now()->toDateString();

        return $cortes->filter(fn ($c) => $c->starts_on->toDateString() <= $today)->last() ?? $cortes->first();
    }

    public function withGroup(?int $groupId): self
    {
        return new self($this->user, $this->institutionId, $this->period, $this->all, $this->offeringIds, $this->homeroomGroupIds, $this->levelId, $groupId);
    }

    public function canSeeGroup(int $groupId): bool
    {
        if ($this->all) {
            return true;
        }

        return SubjectOffering::whereIn('id', $this->offeringIds ?? [])->where('academic_group_id', $groupId)->exists();
    }

    public function canSeeStudent(Student $student): bool
    {
        if ($student->institution_id !== $this->institutionId) {
            return false;
        }
        if ($this->all) {
            return true;
        }

        return DB::table('student_subject_enrollments as sse')->join('enrollments as e', 'e.id', '=', 'sse.enrollment_id')
            ->where('e.student_id', $student->id)->whereIn('sse.subject_offering_id', $this->offeringIds ?? [])->exists();
    }

    /** El docente ve el detalle de convivencia solo si su rol lo permite. */
    public function canSeeCoexistence(): bool
    {
        return $this->user->canAny(['coexistence.view', 'coexistence.referrals']);
    }
}
