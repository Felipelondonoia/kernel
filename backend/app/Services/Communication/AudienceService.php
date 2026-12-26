<?php

namespace App\Services\Communication;

use App\Enums\RoleName;
use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Support\InstitutionContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Público de circulares y eventos: a quién va dirigido y quién lo ve.
 *
 * Un público es {targets: [guardians|students|teachers|staff], level_ids: [], group_ids: []}.
 * Los grados y grupos filtran a acudientes, estudiantes y docentes; los directivos no se filtran.
 */
class AudienceService
{
    public const TARGETS = ['guardians' => 'Acudientes', 'students' => 'Estudiantes', 'teachers' => 'Docentes', 'staff' => 'Directivos y administrativos'];

    public const STAFF_ROLES = [RoleName::Rector, RoleName::AcademicCoordinator, RoleName::AcademicSecretary, RoleName::SchoolCounselor,
        RoleName::AdministrativeStaff, RoleName::InstitutionAdmin];

    /** Grupos donde el docente dicta como titular o es director, en el año vigente. */
    public function teacherGroupIds(User $user, ?int $academicPeriodId = null): array
    {
        $teacherId = $user->teacherProfile()?->id;
        $academicPeriodId ??= AcademicPeriod::currentFor($user->institution_id)?->id;
        if (! $teacherId || ! $academicPeriodId) {
            return [];
        }

        return AcademicGroup::where('academic_period_id', $academicPeriodId)
            ->where(fn ($q) => $q->where('homeroom_teacher_id', $teacherId)
                ->orWhereHas('offerings', fn ($o) => $o->where('status', 'active')->whereHas('leadAssignment', fn ($a) => $a->where('teacher_id', $teacherId))))
            ->pluck('id')->all();
    }

    /**
     * Valida y normaliza el público según quién publica.
     *
     * @param  array<string, mixed>  $audience
     * @return array{targets: list<string>, level_ids: list<int>, group_ids: list<int>}
     */
    public function normalize(User $author, array $audience): array
    {
        $institutionId = InstitutionContext::idFor($author);
        $periodId = AcademicPeriod::currentFor($institutionId)?->id;
        $targets = array_values(array_intersect(array_keys(self::TARGETS), Arr::wrap($audience['targets'] ?? [])));
        $levels = array_values(array_unique(array_map('intval', Arr::wrap($audience['level_ids'] ?? []))));
        $groups = array_values(array_unique(array_map('intval', Arr::wrap($audience['group_ids'] ?? []))));
        if (! $targets) {
            throw ValidationException::withMessages(['audience.targets' => ['Elija al menos un destinatario.']]);
        }
        if ($levels && AcademicLevel::whereHas('program', fn ($p) => $p->where('institution_id', $institutionId))->whereIn('id', $levels)->count() !== count($levels)) {
            throw ValidationException::withMessages(['audience.level_ids' => ['Hay grados que no pertenecen a la institución.']]);
        }
        if ($groups && AcademicGroup::where('institution_id', $institutionId)->where('academic_period_id', $periodId)->whereIn('id', $groups)->count() !== count($groups)) {
            throw ValidationException::withMessages(['audience.group_ids' => ['Hay grupos que no pertenecen al año lectivo vigente.']]);
        }
        if (! $author->can('announcements.create')) {
            // Docente: solo a las familias o estudiantes de sus grupos.
            if (array_diff($targets, ['guardians', 'students'])) {
                throw ValidationException::withMessages(['audience.targets' => ['Solo puede escribir a acudientes y estudiantes de sus grupos.']]);
            }
            $own = $this->teacherGroupIds($author, $periodId);
            if (! $groups || array_diff($groups, $own)) {
                throw ValidationException::withMessages(['audience.group_ids' => ['Elija uno o varios de sus grupos.']]);
            }
            $levels = [];
        }
        if ($groups) {
            $levels = []; // los grupos ya precisan el público
        }

        return ['targets' => $targets, 'level_ids' => $levels, 'group_ids' => $groups];
    }

    /** Grupos del público (vacío = todos). */
    private function groupIds(int $institutionId, int $periodId, array $audience): ?array
    {
        if ($audience['group_ids'] ?? []) {
            return $audience['group_ids'];
        }
        if ($audience['level_ids'] ?? []) {
            return AcademicGroup::where('institution_id', $institutionId)->where('academic_period_id', $periodId)
                ->whereIn('academic_level_id', $audience['level_ids'])->pluck('id')->all();
        }

        return null;
    }

    /**
     * Destinatarios concretos (usuarios activos), uno por usuario.
     *
     * @return Collection<int, array{user_id: int, type: string, student_id: int|null}>
     */
    public function recipients(int $institutionId, array $audience): Collection
    {
        $periodId = AcademicPeriod::currentFor($institutionId)?->id ?? 0;
        $groupIds = $this->groupIds($institutionId, $periodId, $audience);
        $targets = $audience['targets'];
        $out = collect();

        if (array_intersect($targets, ['guardians', 'students'])) {
            $enrollments = Enrollment::with('student:id,person_id')->where('institution_id', $institutionId)->where('academic_period_id', $periodId)
                ->where('status', 'enrolled')->when($groupIds !== null, fn ($q) => $q->whereIn('academic_group_id', $groupIds))->get();
            $studentIds = $enrollments->pluck('student_id')->all();
            if (in_array('students', $targets, true)) {
                $byPerson = $enrollments->mapWithKeys(fn ($e) => [$e->student->person_id => $e->student_id]);
                User::active()->where('institution_id', $institutionId)->whereIn('person_id', $byPerson->keys())->get(['id', 'person_id'])
                    ->each(fn ($u) => $out->push(['user_id' => $u->id, 'type' => 'student', 'student_id' => $byPerson[$u->person_id]]));
            }
            if (in_array('guardians', $targets, true)) {
                $links = Guardian::query()->join('student_guardian', 'student_guardian.guardian_id', '=', 'guardians.id')
                    ->whereIn('student_guardian.student_id', $studentIds)->orderBy('student_guardian.student_id')
                    ->get(['guardians.person_id', 'student_guardian.student_id']);
                $firstChild = $links->groupBy('person_id')->map(fn ($g) => $g->first()->student_id);
                User::active()->where('institution_id', $institutionId)->whereIn('person_id', $firstChild->keys())->role(RoleName::Guardian->value)->get(['id', 'person_id'])
                    ->each(fn ($u) => $out->push(['user_id' => $u->id, 'type' => 'guardian', 'student_id' => $firstChild[$u->person_id]]));
            }
        }
        if (in_array('teachers', $targets, true)) {
            $q = User::active()->where('institution_id', $institutionId)->role(RoleName::Teacher->value);
            if ($groupIds !== null) {
                $teacherPersonIds = AcademicGroup::whereIn('academic_groups.id', $groupIds)->with(['homeroomTeacher:id,person_id', 'offerings.leadAssignment.teacher:id,person_id'])->get()
                    ->flatMap(fn ($g) => collect([$g->homeroomTeacher?->person_id])->merge($g->offerings->map(fn ($o) => $o->leadAssignment?->teacher?->person_id)))
                    ->filter()->unique()->all();
                $q->whereIn('person_id', $teacherPersonIds);
            }
            $q->get(['id'])->each(fn ($u) => $out->push(['user_id' => $u->id, 'type' => 'teacher', 'student_id' => null]));
        }
        if (in_array('staff', $targets, true)) {
            User::active()->where('institution_id', $institutionId)->role(array_map(fn ($r) => $r->value, self::STAFF_ROLES))->get(['id'])
                ->each(fn ($u) => $out->push(['user_id' => $u->id, 'type' => 'staff', 'student_id' => null]));
        }

        return $out->unique('user_id')->values();
    }

    /**
     * Perfil del usuario para decidir qué eventos de la agenda ve.
     *
     * @return array{types: list<string>, group_ids: list<int>, level_ids: list<int>}
     */
    public function profile(User $user): array
    {
        $institutionId = InstitutionContext::idFor($user);
        $periodId = AcademicPeriod::currentFor($institutionId)?->id ?? 0;
        $types = [];
        $groupIds = [];
        if ($user->hasRole(RoleName::Teacher->value)) {
            $types[] = 'teachers';
            $groupIds = array_merge($groupIds, $this->teacherGroupIds($user, $periodId));
        }
        if ($user->hasAnyRole(array_map(fn ($r) => $r->value, [...self::STAFF_ROLES, RoleName::SuperAdmin]))) {
            $types[] = 'staff';
        }
        if ($user->person_id) {
            $own = Student::where('person_id', $user->person_id)->pluck('id');
            $kids = Student::whereHas('guardians', fn ($g) => $g->where('guardians.person_id', $user->person_id))->pluck('id');
            if ($own->isNotEmpty()) {
                $types[] = 'students';
            }
            if ($kids->isNotEmpty()) {
                $types[] = 'guardians';
            }
            $groupIds = array_merge($groupIds, Enrollment::whereIn('student_id', $own->merge($kids))->where('academic_period_id', $periodId)
                ->where('status', 'enrolled')->pluck('academic_group_id')->all());
        }
        $groupIds = array_values(array_unique($groupIds));
        $levelIds = AcademicGroup::whereIn('id', $groupIds)->pluck('academic_level_id')->unique()->values()->all();

        return ['types' => array_values(array_unique($types)), 'group_ids' => $groupIds, 'level_ids' => $levelIds];
    }

    /** ¿El público incluye a este perfil? Los directivos ven todo lo dirigido a directivos sin filtro de grupo. */
    public function matches(array $audience, array $profile): bool
    {
        foreach (array_intersect($audience['targets'] ?? [], $profile['types']) as $target) {
            if ($target === 'staff') {
                return true;
            }
            if ($audience['group_ids'] ?? []) {
                if (array_intersect($audience['group_ids'], $profile['group_ids'])) {
                    return true;
                }
            } elseif ($audience['level_ids'] ?? []) {
                if (array_intersect($audience['level_ids'], $profile['level_ids'])) {
                    return true;
                }
            } else {
                return true;
            }
        }

        return false;
    }

    private const SHORT = ['guardians' => 'acudientes', 'students' => 'estudiantes', 'teachers' => 'docentes', 'staff' => 'directivos'];

    /** Descripción legible: «Acudientes y estudiantes · 601, 602». */
    public function describe(array $audience): string
    {
        $who = array_values(array_map(fn ($t) => self::SHORT[$t], array_intersect(array_keys(self::SHORT), $audience['targets'] ?? [])));
        $who = Str::ucfirst(count($who) > 1 ? implode(', ', array_slice($who, 0, -1)).' y '.end($who) : ($who[0] ?? ''));
        if ($audience['group_ids'] ?? []) {
            return $who.' · '.AcademicGroup::whereIn('id', $audience['group_ids'])->pluck('code')->sort(SORT_NATURAL)->implode(', ');
        }
        if ($audience['level_ids'] ?? []) {
            return $who.' · '.AcademicLevel::whereIn('id', $audience['level_ids'])->orderBy('sequence')->pluck('name')->implode(', ');
        }

        return $who.' · toda la institución';
    }
}
