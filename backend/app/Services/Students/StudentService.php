<?php

namespace App\Services\Students;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicGroup;
use App\Models\Guardian;
use App\Models\Person;
use App\Models\Student;
use App\Models\StudentObservation;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Registro de estudiantes: identidad (people), datos del estudiante, perfil sensible,
 * acudientes y observador. Toda escritura queda auditada sin copiar datos sensibles a la bitácora.
 */
class StudentService
{
    public const PERSON_FIELDS = [
        'document_type', 'document_number', 'first_name', 'middle_name', 'last_name', 'second_last_name',
        'birth_date', 'sex', 'email', 'phone', 'mobile', 'address', 'city', 'emergency_contact_name', 'emergency_contact_phone',
    ];

    public const STUDENT_FIELDS = ['student_code', 'admission_date', 'previous_school'];

    public const GUARDIAN_PERSON_FIELDS = ['document_type', 'document_number', 'first_name', 'middle_name', 'last_name', 'second_last_name', 'email', 'phone', 'mobile', 'address', 'city'];

    public const LINK_FIELDS = ['relationship', 'is_primary', 'lives_with_student', 'can_pick_up', 'is_financial_responsible'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EnrollmentService $enrollments,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(int $institutionId, array $data): Student
    {
        return DB::transaction(function () use ($institutionId, $data) {
            $person = Person::create([...Arr::only($data['person'], self::PERSON_FIELDS), 'institution_id' => $institutionId]);
            $student = Student::create([
                ...Arr::only($data, self::STUDENT_FIELDS),
                'institution_id' => $institutionId,
                'person_id' => $person->id,
                'student_code' => $data['student_code'] ?? $this->nextCode($institutionId),
                'status' => 'active',
            ]);
            if (isset($data['profile'])) {
                $student->profile()->create(Arr::only($data['profile'], StudentProfile::FIELDS));
            }
            $this->audit->log('student.created', $student, [], ['student_code' => $student->student_code, 'name' => $person->full_name]);

            foreach ($data['guardians'] ?? [] as $g) {
                $this->linkGuardian($student, $g);
            }
            if (! empty($data['academic_group_id'])) {
                $this->enrollments->enroll($student, AcademicGroup::findOrFail($data['academic_group_id']), $data['admission_date'] ?? null);
            }

            return $student;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Student $student, array $data): Student
    {
        return DB::transaction(function () use ($student, $data) {
            $person = $student->person;
            $old = [...Arr::only($person->getAttributes(), self::PERSON_FIELDS), ...Arr::only($student->getAttributes(), self::STUDENT_FIELDS)];
            if (isset($data['person'])) {
                $person->fill(Arr::only($data['person'], self::PERSON_FIELDS))->save();
            }
            $student->fill(Arr::only($data, self::STUDENT_FIELDS))->save();
            $new = [...Arr::only($person->fresh()->getAttributes(), self::PERSON_FIELDS), ...Arr::only($student->fresh()->getAttributes(), self::STUDENT_FIELDS)];
            $changed = array_keys(array_filter($new, fn ($v, $k) => ($old[$k] ?? null) != $v, ARRAY_FILTER_USE_BOTH));

            if (array_key_exists('profile', $data) && $data['profile'] !== null) {
                $profile = $student->profile ?? new StudentProfile(['student_id' => $student->id]);
                $profile->fill(Arr::only($data['profile'], StudentProfile::FIELDS));
                if ($profile->isDirty()) {
                    $changed[] = 'profile';
                }
                $profile->save();
            }
            // Solo los nombres de los campos: los valores pueden ser datos sensibles.
            if ($changed !== []) {
                $this->audit->log('student.updated', $student, [], ['fields' => array_values($changed)]);
            }

            return $student;
        });
    }

    public function setStatus(Student $student, string $status): Student
    {
        $current = $student->enrollments()->where('status', 'enrolled')->with('group:id,code')->first();
        if ($status !== 'active' && $current) {
            throw new BusinessRuleException(
                "El estudiante tiene matrícula vigente en el grupo {$current->group?->code}. Retírelo de la matrícula primero.",
                'student_enrolled',
            );
        }

        return DB::transaction(function () use ($student, $status) {
            $old = $student->status;
            $student->forceFill(['status' => $status])->save();
            $this->audit->log('student.status_changed', $student, ['status' => $old], ['status' => $status]);

            return $student;
        });
    }

    /**
     * Vincula un acudiente. Si la persona ya existe (mismo documento), se reutiliza: así los hermanos
     * comparten acudiente y sus datos no se duplican.
     *
     * @param  array<string, mixed>  $data
     */
    public function linkGuardian(Student $student, array $data): Guardian
    {
        return DB::transaction(function () use ($student, $data) {
            $p = $data['person'];
            $person = Person::where('institution_id', $student->institution_id)
                ->where('document_type', $p['document_type'])->where('document_number', $p['document_number'])->first();
            if ($person?->id === $student->person_id) {
                throw new BusinessRuleException('El estudiante no puede ser su propio acudiente.', 'guardian_is_student');
            }
            if ($person) {
                // Completa datos vacíos sin sobrescribir lo que otra ficha ya registró.
                $person->fill(array_filter(Arr::only($p, self::GUARDIAN_PERSON_FIELDS), fn ($v, $k) => $v !== null && $person->{$k} === null, ARRAY_FILTER_USE_BOTH))->save();
            } else {
                $person = Person::create([...Arr::only($p, self::GUARDIAN_PERSON_FIELDS), 'institution_id' => $student->institution_id]);
            }
            $guardian = Guardian::firstOrCreate(['person_id' => $person->id], ['institution_id' => $student->institution_id]);
            $guardian->fill(Arr::only($data, ['occupation', 'workplace']))->save();

            if ($student->guardians()->whereKey($guardian->id)->exists()) {
                throw new BusinessRuleException("{$person->full_name} ya es acudiente de este estudiante.", 'guardian_already_linked');
            }
            $link = Arr::only($data, self::LINK_FIELDS);
            $isFirst = ! $student->guardians()->exists();
            $link['is_primary'] = ($link['is_primary'] ?? false) || $isFirst;
            if ($link['is_primary']) {
                DB::table('student_guardian')->where('student_id', $student->id)->update(['is_primary' => false]);
            }
            $student->guardians()->attach($guardian->id, $link);
            $this->audit->log('student.guardian_linked', $student, [], ['guardian' => $person->full_name, 'relationship' => $link['relationship']]);

            return $guardian;
        });
    }

    /** @param array<string, mixed> $data */
    public function updateGuardian(Student $student, Guardian $guardian, array $data): void
    {
        DB::transaction(function () use ($student, $guardian, $data) {
            if (isset($data['person'])) {
                $guardian->person->fill(Arr::only($data['person'], self::GUARDIAN_PERSON_FIELDS))->save();
            }
            $guardian->fill(Arr::only($data, ['occupation', 'workplace']))->save();
            $link = Arr::only($data, self::LINK_FIELDS);
            if (($link['is_primary'] ?? false) === true) {
                DB::table('student_guardian')->where('student_id', $student->id)->update(['is_primary' => false]);
            }
            if (($link['is_primary'] ?? null) === false && $this->isPrimary($student, $guardian)) {
                unset($link['is_primary']); // Siempre debe haber un acudiente principal.
            }
            if ($link) {
                $student->guardians()->updateExistingPivot($guardian->id, $link);
            }
            $this->audit->log('student.guardian_updated', $student, [], ['guardian' => $guardian->person->full_name]);
        });
    }

    public function unlinkGuardian(Student $student, Guardian $guardian): void
    {
        DB::transaction(function () use ($student, $guardian) {
            $wasPrimary = $this->isPrimary($student, $guardian);
            $student->guardians()->detach($guardian->id);
            if ($wasPrimary) {
                $next = DB::table('student_guardian')->where('student_id', $student->id)->orderBy('id')->value('id');
                if ($next) {
                    DB::table('student_guardian')->where('id', $next)->update(['is_primary' => true]);
                }
            }
            $this->audit->log('student.guardian_unlinked', $student, ['guardian' => $guardian->person->full_name], []);
        });
    }

    /** @param array<string, mixed> $data */
    public function addObservation(User $author, Student $student, array $data, ?int $academicPeriodId): StudentObservation
    {
        $obs = StudentObservation::create([
            ...Arr::only($data, ['type', 'observed_on', 'description', 'actions_taken', 'is_confidential']),
            'institution_id' => $student->institution_id, 'student_id' => $student->id,
            'academic_period_id' => $academicPeriodId, 'recorded_by' => $author->id,
        ]);
        $this->audit->log('student.observation_added', $obs, [], ['student' => $student->student_code, 'type' => $obs->type, 'confidential' => $obs->is_confidential]);

        return $obs;
    }

    /** @param array<string, mixed> $data */
    public function updateObservation(StudentObservation $obs, array $data): StudentObservation
    {
        $obs->fill(Arr::only($data, ['type', 'observed_on', 'description', 'actions_taken', 'is_confidential']));
        $fields = array_keys($obs->getDirty());
        $obs->save();
        if ($fields) {
            $this->audit->log('student.observation_updated', $obs, [], ['fields' => $fields]);
        }

        return $obs;
    }

    /** Código consecutivo: año de ingreso + 4 dígitos (p. ej. 20260211). */
    public function nextCode(int $institutionId): string
    {
        $year = now()->year;
        $last = Student::withTrashed()->where('institution_id', $institutionId)->where('student_code', 'like', "{$year}____")
            ->whereRaw('student_code REGEXP ?', ['^[0-9]{8}$'])->max('student_code');

        return $last ? (string) ((int) $last + 1) : "{$year}0001";
    }

    private function isPrimary(Student $student, Guardian $guardian): bool
    {
        return (bool) DB::table('student_guardian')->where('student_id', $student->id)->where('guardian_id', $guardian->id)->value('is_primary');
    }
}
