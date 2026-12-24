<?php

namespace App\Services\Students;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicGroup;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Matrícula de estudiantes en grupos. La matrícula es única por estudiante y periodo; al matricular,
 * trasladar o retirar se sincronizan las inscripciones a las asignaturas del grupo, que son las filas
 * de las planillas de notas. Las inscripciones anteriores se conservan (con sus notas) como historial.
 */
class EnrollmentService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function enroll(Student $student, AcademicGroup $group, ?string $date = null): Enrollment
    {
        $this->assertGroupUsable($student, $group);

        return DB::transaction(function () use ($student, $group, $date) {
            $this->lockGroup($group);
            $existing = Enrollment::where('student_id', $student->id)->where('academic_period_id', $group->academic_period_id)->lockForUpdate()->first();
            if ($existing?->status === 'enrolled') {
                throw new BusinessRuleException(
                    "El estudiante ya está matriculado en el grupo {$existing->group?->code} en este periodo. Use «Trasladar» para cambiarlo de grupo.",
                    'already_enrolled',
                );
            }
            $this->assertCapacity($group);

            $enrollment = $existing ?? new Enrollment(['institution_id' => $student->institution_id, 'student_id' => $student->id, 'academic_period_id' => $group->academic_period_id]);
            $enrollment->fill([
                'academic_group_id' => $group->id, 'status' => 'enrolled',
                'enrolled_at' => $date ?? now()->toDateString(), 'withdrawn_at' => null, 'withdrawal_reason' => null,
            ])->save();
            $this->syncSubjects($enrollment);
            if ($student->status !== 'active') {
                $student->forceFill(['status' => 'active'])->save();
            }
            $this->audit->log($existing ? 'enrollment.reactivated' : 'enrollment.created', $enrollment, [], ['student' => $student->student_code, 'group' => $group->code]);

            return $enrollment;
        });
    }

    public function transfer(Enrollment $enrollment, AcademicGroup $group, string $reason): Enrollment
    {
        $student = $enrollment->student;
        $this->assertGroupUsable($student, $group);
        if ($enrollment->status !== 'enrolled') {
            throw new BusinessRuleException('Solo se puede trasladar una matrícula vigente.', 'enrollment_not_active');
        }
        if ($group->academic_period_id !== $enrollment->academic_period_id) {
            throw new BusinessRuleException('El traslado debe ser a un grupo del mismo periodo académico.', 'different_period');
        }
        if ($group->id === $enrollment->academic_group_id) {
            throw new BusinessRuleException('El estudiante ya pertenece a ese grupo.', 'same_group');
        }

        return DB::transaction(function () use ($enrollment, $group, $reason, $student) {
            $this->lockGroup($group);
            $this->assertCapacity($group);
            $from = $enrollment->group?->code;
            $enrollment->forceFill(['academic_group_id' => $group->id])->save();
            $this->syncSubjects($enrollment);
            $this->audit->log('enrollment.transferred', $enrollment, ['group' => $from], ['group' => $group->code, 'reason' => $reason, 'student' => $student->student_code]);

            return $enrollment;
        });
    }

    public function withdraw(Enrollment $enrollment, string $date, string $reason): Enrollment
    {
        if ($enrollment->status !== 'enrolled') {
            throw new BusinessRuleException('La matrícula ya no está vigente.', 'enrollment_not_active');
        }
        if ($enrollment->period?->isClosed()) {
            throw new BusinessRuleException('El periodo académico está cerrado; su matrícula no se puede modificar.', 'period_closed');
        }

        return DB::transaction(function () use ($enrollment, $date, $reason) {
            $enrollment->forceFill(['status' => 'withdrawn', 'withdrawn_at' => $date, 'withdrawal_reason' => $reason])->save();
            $this->syncSubjects($enrollment);
            $enrollment->student->forceFill(['status' => 'withdrawn'])->save();
            $this->audit->log('enrollment.withdrawn', $enrollment, ['status' => 'enrolled'], ['status' => 'withdrawn', 'date' => $date, 'reason' => $reason]);

            return $enrollment;
        });
    }

    /**
     * Deja activas exactamente las inscripciones a las asignaturas vigentes del grupo de la matrícula.
     * Las demás quedan como «transferred» (cambio de grupo) o «withdrawn» (retiro), sin borrar notas.
     */
    public function syncSubjects(Enrollment $enrollment): void
    {
        $offeringIds = $enrollment->status === 'enrolled' && $enrollment->academic_group_id
            ? SubjectOffering::where('academic_group_id', $enrollment->academic_group_id)->where('status', 'active')->pluck('id')->all()
            : [];

        foreach ($offeringIds as $oid) {
            StudentSubjectEnrollment::updateOrCreate(['enrollment_id' => $enrollment->id, 'subject_offering_id' => $oid], ['status' => 'active']);
        }
        StudentSubjectEnrollment::where('enrollment_id', $enrollment->id)->where('status', 'active')
            ->whereNotIn('subject_offering_id', $offeringIds ?: [0])
            ->update(['status' => $enrollment->status === 'enrolled' ? 'transferred' : 'withdrawn', 'updated_at' => now()]);
    }

    /** Inscribe a los estudiantes matriculados del grupo en asignaturas agregadas después de la matrícula. */
    public function syncGroup(AcademicGroup $group): void
    {
        Enrollment::where('academic_group_id', $group->id)->where('status', 'enrolled')->get()
            ->each(fn (Enrollment $e) => $this->syncSubjects($e));
    }

    public function enrolledCount(AcademicGroup $group): int
    {
        return Enrollment::where('academic_group_id', $group->id)->where('status', 'enrolled')->count();
    }

    private function assertGroupUsable(Student $student, AcademicGroup $group): void
    {
        if ($group->institution_id !== $student->institution_id) {
            throw new BusinessRuleException('El grupo no pertenece a la institución del estudiante.', 'group_mismatch');
        }
        if (! $group->is_active) {
            throw new BusinessRuleException("El grupo {$group->code} está inactivo.", 'group_inactive');
        }
        if ($group->period->isClosed()) {
            throw new BusinessRuleException('El periodo académico del grupo está cerrado.', 'period_closed');
        }
        if (in_array($student->status, ['graduated', 'inactive'], true)) {
            throw new BusinessRuleException('El estudiante está '.mb_strtolower(Student::STATUSES[$student->status]).'; reactívelo antes de matricularlo.', 'student_not_active');
        }
    }

    private function lockGroup(AcademicGroup $group): void
    {
        AcademicGroup::whereKey($group->id)->lockForUpdate()->first();
    }

    private function assertCapacity(AcademicGroup $group): void
    {
        $count = $this->enrolledCount($group);
        if ($count >= $group->capacity) {
            throw new BusinessRuleException("El grupo {$group->code} está completo ({$count} de {$group->capacity} cupos).", 'group_full');
        }
    }
}
