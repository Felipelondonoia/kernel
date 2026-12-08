<?php

namespace App\Services\Academic;

use App\Enums\RoleName;
use App\Enums\TeacherStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Person;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AccessControlService;
use App\Services\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Registro de docentes: crea la identidad (people), la participación docente (teachers),
 * su idoneidad (asignaturas) y, si se solicita, la cuenta de acceso con rol Docente.
 */
class TeacherService
{
    public const PERSON_FIELDS = [
        'document_type', 'document_number', 'first_name', 'middle_name', 'last_name',
        'second_last_name', 'birth_date', 'email', 'phone', 'mobile', 'address', 'city',
    ];

    public const TEACHER_FIELDS = [
        'employee_code', 'hire_date', 'contract_type', 'specialty', 'education_level',
        'max_weekly_hours', 'main_campus_id',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AccessControlService $access,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(User $actor, int $institutionId, array $data): Teacher
    {
        $account = $data['account'] ?? null;
        if ($account && ! ($actor->can('users.create') && $actor->can('users.assign_roles'))) {
            throw new AuthorizationException('Crear la cuenta de acceso requiere permisos de gestión de usuarios.');
        }

        return DB::transaction(function () use ($actor, $institutionId, $data, $account) {
            $person = Person::create([...Arr::only($data['person'], self::PERSON_FIELDS), 'institution_id' => $institutionId]);

            $teacher = Teacher::create([
                ...Arr::only($data, self::TEACHER_FIELDS),
                'institution_id' => $institutionId,
                'person_id' => $person->id,
                'status' => TeacherStatus::Active,
            ]);
            $teacher->subjects()->sync($data['subject_ids'] ?? []);

            $this->audit->log('teacher.created', $teacher, [], [
                'employee_code' => $teacher->employee_code,
                'name' => $person->full_name,
                'subjects' => $teacher->subjects()->pluck('code')->all(),
            ]);

            if ($account) {
                $user = User::create([
                    'institution_id' => $institutionId,
                    'person_id' => $person->id,
                    'name' => trim($person->first_name.' '.$person->last_name),
                    'email' => $account['email'],
                    'password' => $account['password'],
                    'must_change_password' => true,
                    'is_active' => true,
                ]);
                $this->audit->log('user.created', $user, [], ['name' => $user->name, 'email' => $user->email, 'linked_teacher' => $teacher->id]);
                $this->access->syncUserRoles($actor, $user, [RoleName::Teacher->value]);
            }

            return $teacher;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Teacher $teacher, array $data): Teacher
    {
        return DB::transaction(function () use ($teacher, $data) {
            $person = $teacher->person;
            $old = [...Arr::only($person->getAttributes(), self::PERSON_FIELDS), ...Arr::only($teacher->getAttributes(), self::TEACHER_FIELDS),
                'subjects' => $teacher->subjects()->pluck('subjects.code')->sort()->values()->all()];

            if (isset($data['person'])) {
                $person->fill(Arr::only($data['person'], self::PERSON_FIELDS))->save();
            }
            $teacher->fill(Arr::only($data, self::TEACHER_FIELDS))->save();

            if (array_key_exists('subject_ids', $data)) {
                $this->assertKeepsAssignedSubjects($teacher, $data['subject_ids']);
                $teacher->subjects()->sync($data['subject_ids']);
            }

            $new = [...Arr::only($person->fresh()->getAttributes(), self::PERSON_FIELDS), ...Arr::only($teacher->fresh()->getAttributes(), self::TEACHER_FIELDS),
                'subjects' => $teacher->subjects()->pluck('subjects.code')->sort()->values()->all()];
            $changedKeys = array_keys(array_filter($new, fn ($v, $k) => ($old[$k] ?? null) != $v, ARRAY_FILTER_USE_BOTH));
            if ($changedKeys !== []) {
                $this->audit->log('teacher.updated', $teacher, Arr::only($old, $changedKeys), Arr::only($new, $changedKeys));
            }

            return $teacher;
        });
    }

    public function setStatus(Teacher $teacher, TeacherStatus $status): Teacher
    {
        if ($status !== TeacherStatus::Active) {
            $active = $teacher->activeAssignments()->count();
            if ($active > 0) {
                throw new BusinessRuleException(
                    "El docente tiene {$active} asignaturas asignadas vigentes. Reasígnelas antes de cambiar su estado.",
                    'teacher_has_assignments',
                );
            }
        }

        return DB::transaction(function () use ($teacher, $status) {
            $old = $teacher->status->value;
            $teacher->forceFill(['status' => $status])->save();
            $this->audit->log('teacher.status_changed', $teacher, ['status' => $old], ['status' => $status->value]);

            return $teacher;
        });
    }

    /** No se puede retirar la idoneidad de una asignatura que el docente dicta actualmente. */
    private function assertKeepsAssignedSubjects(Teacher $teacher, array $subjectIds): void
    {
        $inUse = $teacher->activeAssignments()
            ->join('subject_offerings', 'subject_offerings.id', '=', 'teaching_assignments.subject_offering_id')
            ->join('subjects', 'subjects.id', '=', 'subject_offerings.subject_id')
            ->whereNotIn('subjects.id', $subjectIds ?: [0])
            ->distinct()->pluck('subjects.name');

        if ($inUse->isNotEmpty()) {
            throw new BusinessRuleException(
                'No puede retirar asignaturas que el docente dicta actualmente: '.$inUse->implode(', ').'. Reasigne esas clases primero.',
                'subject_in_use',
            );
        }
    }
}
