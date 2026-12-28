<?php

namespace App\Services\Admissions;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\Enrollment;
use App\Models\Renewal;
use App\Models\Student;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Analytics\AnalyticsScope;
use App\Services\Analytics\CommissionService;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use App\Services\Finance\FinanceService;
use App\Services\Finance\FinanceSettings;
use App\Services\Students\EnrollmentService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Renovación de antiguos: la plataforma propone el grado del año siguiente con la decisión de la comisión de
 * evaluación, la familia confirma desde su cuenta y secretaría matricula en los grupos del año destino.
 */
class RenewalService
{
    public function __construct(
        private readonly AdmissionContext $ctx,
        private readonly CommissionService $commission,
        private readonly EnrollmentService $enrollments,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    private function target(int $inst): AcademicPeriod
    {
        return $this->ctx->target($inst) ?? throw new BusinessRuleException('No hay un año lectivo siguiente para matricular.', 'no_target_period');
    }

    /**
     * Crea las renovaciones de los matriculados del año en curso y actualiza la promoción de las que aún no se han
     * resuelto ni matriculado (el consolidado puede cambiar hasta el cierre del año).
     */
    public function generate(User $user): array
    {
        $inst = $user->institution_id;
        $source = $this->ctx->source($inst) ?? throw new BusinessRuleException('No hay año lectivo en curso.', 'no_source_period');
        $target = $this->target($inst);
        $scope = new AnalyticsScope($user, $inst, $source, true, null, []);
        $existing = Renewal::where('academic_period_id', $target->id)->get()->keyBy('student_id');
        $levels = AcademicLevel::all()->keyBy('id');
        $created = 0;
        $updated = 0;
        $notifyStudents = [];

        $groups = AcademicGroup::where('academic_period_id', $source->id)->where('is_active', true)->get();
        DB::transaction(function () use ($groups, $scope, $existing, $levels, $target, $inst, &$created, &$updated, &$notifyStudents) {
            foreach ($groups as $g) {
                $decisions = collect($this->commission->consolidated($scope, $g->id, null)['students'])->keyBy('student_id');
                $level = $levels[$g->academic_level_id];
                $next = $this->ctx->nextLevel($level);
                $enrolled = Enrollment::where('academic_group_id', $g->id)->where('status', 'enrolled')->get();
                foreach ($enrolled as $e) {
                    $d = $decisions->get($e->student_id);
                    $promotion = $d['status'] ?? 'pending';
                    if ($promotion !== 'not_promoted' && ! $next) {
                        $promotion = $promotion === 'promoted' ? 'graduated' : $promotion;
                    }
                    $proposed = match ($promotion) {
                        'not_promoted' => $level->id,
                        'graduated' => null,
                        default => $next?->id ?? $level->id,
                    };
                    $fields = ['promotion' => $promotion, 'failing_subjects' => (int) ($d['failing'] ?? 0), 'proposed_level_id' => $proposed];
                    $r = $existing->get($e->student_id);
                    if ($r) {
                        if ($r->resolved_by === null && $r->status !== 'enrolled') {
                            $r->fill($fields);
                            if ($promotion === 'graduated') {
                                $r->status = 'graduated';
                            } elseif ($r->status === 'graduated') {
                                $r->status = 'pending';
                            }
                            if ($r->isDirty()) {
                                $r->save();
                                $updated++;
                            }
                        }

                        continue;
                    }
                    Renewal::create([...$fields, 'institution_id' => $inst, 'student_id' => $e->student_id, 'from_enrollment_id' => $e->id,
                        'academic_period_id' => $target->id, 'from_level_id' => $level->id, 'status' => $promotion === 'graduated' ? 'graduated' : 'pending']);
                    $created++;
                    if ($promotion !== 'graduated') {
                        $notifyStudents[] = $e->student_id;
                    }
                }
            }
        });
        $this->audit->log('admissions.renewals_generated', $target, [], ['created' => $created, 'updated' => $updated]);

        // Aviso a las familias con cuenta.
        $this->notifications->safely(function () use ($notifyStudents, $inst, $target) {
            Student::with(['person', 'guardians.person'])->whereIn('id', $notifyStudents)->get()->each(function (Student $s) use ($inst, $target) {
                $users = User::whereIn('person_id', $s->guardians->pluck('person_id'))->where('is_active', true)->pluck('id');
                $this->notifications->notify($inst, $users, 'admission', 'Renueve la matrícula de '.$s->person->first_name.' para el '.Str::lower($target->name),
                    'Confirme si continúa en el colegio y actualice sus datos.', '/renovar-matricula', $s->id, 'renewal-'.$target->id.'-'.$s->id);
            });
        });

        return ['created' => $created, 'updated' => $updated];
    }

    public function index(User $user, array $f): array
    {
        $inst = $user->institution_id;
        $target = $this->ctx->target($inst);
        if (! $target) {
            return ['target' => null, 'rows' => [], 'counts' => []];
        }
        $all = Renewal::with(['student.person', 'fromEnrollment.group:id,code', 'fromLevel:id,name', 'proposedLevel:id,name', 'enrollment.group:id,code', 'confirmer:id,name'])
            ->where('academic_period_id', $target->id)->where('institution_id', $inst)->get();
        $rows = $all
            ->when(! empty($f['level_id']), fn ($c) => $c->where('from_level_id', (int) $f['level_id']))
            ->when(! empty($f['status']), fn ($c) => $c->where('status', $f['status']))
            ->when(! empty($f['promotion']), fn ($c) => $c->where('promotion', $f['promotion']));
        if ($search = Str::lower(Str::ascii(trim($f['search'] ?? '')))) {
            $rows = $rows->filter(fn (Renewal $r) => str_contains(Str::lower(Str::ascii($r->student->person->full_name.' '.$r->student->student_code)), $search));
        }

        return [
            'target' => ['id' => $target->id, 'name' => $target->name],
            'counts' => collect(Renewal::STATUSES)->map(fn ($l, $k) => $all->where('status', $k)->count())->all()
                + ['total' => $all->count(), 'unresolved' => $all->where('promotion', 'pending')->where('status', '!=', 'declined')->count()],
            'rows' => $rows->sortBy(fn (Renewal $r) => [$r->fromEnrollment?->group?->code, $r->student->person->last_name, $r->student->person->first_name])
                ->map(fn (Renewal $r) => $this->row($r))->values(),
        ];
    }

    public function row(Renewal $r): array
    {
        $p = $r->student->person;

        return [
            'id' => $r->id, 'student_id' => $r->student_id, 'student' => trim($p->last_name.' '.$p->second_last_name).', '.trim($p->first_name.' '.$p->middle_name),
            'code' => $r->student->student_code, 'from_group' => $r->fromEnrollment?->group?->code, 'from_level' => $r->fromLevel?->name,
            'proposed_level_id' => $r->proposed_level_id, 'proposed_level' => $r->proposedLevel?->name,
            'promotion' => $r->promotion, 'promotion_label' => Renewal::PROMOTIONS[$r->promotion] ?? $r->promotion, 'failing_subjects' => $r->failing_subjects,
            'resolved' => $r->resolved_by !== null,
            'status' => $r->status, 'status_label' => Renewal::STATUSES[$r->status] ?? $r->status,
            'family_confirmed_at' => $r->family_confirmed_at?->toIso8601String(), 'confirmed_by' => $r->confirmer?->name,
            'decline_reason' => $r->decline_reason, 'group' => $r->enrollment?->group?->code, 'enrollment_id' => $r->enrollment_id,
        ];
    }

    /** Coordinación decide la promoción de quien quedó pendiente de nivelación (o corrige la propuesta). */
    public function resolve(User $user, Renewal $r, string $promotion): Renewal
    {
        $this->assertSame($user, $r);
        if ($r->status === 'enrolled') {
            throw new BusinessRuleException('El estudiante ya está matriculado en el año siguiente.', 'already_enrolled');
        }
        $from = AcademicLevel::findOrFail($r->from_level_id);
        $next = $this->ctx->nextLevel($from);
        if ($promotion === 'promoted' && ! $next) {
            $promotion = 'graduated';
        }
        $old = $r->only(['promotion', 'proposed_level_id']);
        $r->fill([
            'promotion' => $promotion, 'resolved_by' => $user->id,
            'proposed_level_id' => match ($promotion) {
                'not_promoted' => $from->id, 'graduated' => null, default => $next->id
            },
            'status' => $promotion === 'graduated' ? 'graduated' : ($r->status === 'graduated' ? 'pending' : $r->status),
        ])->save();
        $this->audit->log('admissions.renewal_resolved', $r, $old, $r->only(['promotion', 'proposed_level_id']));

        return $r;
    }

    /** Secretaría registra la respuesta de una familia que se acercó al colegio. */
    public function setStatus(User $user, Renewal $r, string $status, ?string $reason): Renewal
    {
        $this->assertSame($user, $r);
        if (in_array($r->status, ['enrolled', 'graduated'], true)) {
            throw new BusinessRuleException('Esta renovación ya no se puede cambiar.', 'renewal_closed');
        }
        $r->fill(['status' => $status, 'decline_reason' => $status === 'declined' ? $reason : null,
            'family_confirmed_at' => $status === 'confirmed' ? now() : null, 'family_confirmed_by' => $status === 'confirmed' ? $user->id : null])->save();
        $this->audit->log('admissions.renewal_'.$status, $r, [], ['student_id' => $r->student_id, 'by' => 'staff']);

        return $r;
    }

    // ── Familia ───────────────────────────────────────────────────────────

    public function family(User $user): array
    {
        $inst = $user->institution_id;
        $target = $this->ctx->target($inst);
        if (! $target || ! $user->person_id) {
            return ['target' => $target ? ['id' => $target->id, 'name' => $target->name] : null, 'children' => []];
        }
        $students = Student::whereHas('guardians', fn ($q) => $q->where('guardians.person_id', $user->person_id))->pluck('id');
        $renewals = Renewal::with(['student.person', 'student.profile', 'fromEnrollment.group:id,code', 'fromLevel:id,name', 'proposedLevel:id,name', 'enrollment.group:id,code', 'confirmer:id,name'])
            ->where('academic_period_id', $target->id)->whereIn('student_id', $students)->get();
        $me = $user->person;

        return [
            'target' => ['id' => $target->id, 'name' => $target->name, 'starts_on' => $target->starts_on->toDateString()],
            'guardian' => ['mobile' => $me?->mobile, 'email' => $me?->email],
            'children' => $renewals->map(fn (Renewal $r) => [
                ...$this->row($r),
                'name' => $r->student->person->full_name,
                'data' => ['address' => $r->student->person->address, 'health_insurer' => $r->student->profile?->health_insurer],
                'can_answer' => in_array($r->status, ['pending', 'confirmed', 'declined'], true),
            ])->values(),
        ];
    }

    /** @param array{continue: bool, reason?: ?string, address?: ?string, health_insurer?: ?string, guardian_mobile?: ?string, guardian_email?: ?string} $data */
    public function answer(User $user, Renewal $r, array $data): Renewal
    {
        $student = $r->student;
        abort_unless($user->can('admissions.renew') && $user->person_id && $student->guardians()->where('guardians.person_id', $user->person_id)->exists(), 403);
        if (! in_array($r->status, ['pending', 'confirmed', 'declined'], true)) {
            throw new BusinessRuleException('La matrícula ya está hecha; comuníquese con secretaría para cambios.', 'renewal_closed');
        }
        DB::transaction(function () use ($user, $r, $student, $data) {
            if ($data['continue']) {
                $changed = [];
                if (array_key_exists('address', $data) && $data['address'] !== null && $data['address'] !== $student->person->address) {
                    $student->person->update(['address' => $data['address']]);
                    $changed[] = 'address';
                }
                if (array_key_exists('health_insurer', $data) && $data['health_insurer'] !== null) {
                    $profile = $student->profile ?? new StudentProfile(['student_id' => $student->id]);
                    if ($profile->health_insurer !== $data['health_insurer']) {
                        $profile->fill(['health_insurer' => $data['health_insurer']])->save();
                        $changed[] = 'health_insurer';
                    }
                }
                $me = $user->person;
                foreach (['guardian_mobile' => 'mobile', 'guardian_email' => 'email'] as $in => $col) {
                    if (! empty($data[$in]) && $me && $me->{$col} !== $data[$in]) {
                        $me->update([$col => $data[$in]]);
                        $changed[] = $in;
                    }
                }
                $r->fill(['status' => 'confirmed', 'decline_reason' => null, 'family_confirmed_by' => $user->id, 'family_confirmed_at' => now()])->save();
                // Solo los nombres de los campos: los valores son datos personales.
                $this->audit->log('admissions.renewal_confirmed', $r, [], ['student_id' => $student->id, 'updated_fields' => $changed]);
            } else {
                $r->fill(['status' => 'declined', 'decline_reason' => $data['reason'] ?? null, 'family_confirmed_by' => $user->id, 'family_confirmed_at' => now()])->save();
                $this->audit->log('admissions.renewal_declined', $r, [], ['student_id' => $student->id]);
            }
        });

        return $r;
    }

    // ── Matrícula en el año destino ───────────────────────────────────────

    /**
     * Matricula las renovaciones confirmadas. Sin grupo, la plataforma elige: el grupo con el mismo número
     * (601 → 701) si tiene cupo, o el grupo del grado con más cupo libre.
     *
     * @param  list<int>  $ids
     */
    public function enroll(User $user, array $ids, ?int $groupId): array
    {
        $inst = $user->institution_id;
        $target = $this->target($inst);
        $renewals = Renewal::with(['student.person', 'fromEnrollment.group'])->where('academic_period_id', $target->id)->where('institution_id', $inst)->whereIn('id', $ids)->get();
        $groups = AcademicGroup::with('period')->where('academic_period_id', $target->id)->where('is_active', true)->get();
        $fixed = $groupId ? $groups->firstWhere('id', $groupId) ?? throw new BusinessRuleException('El grupo no es del año lectivo siguiente.', 'group_not_in_target') : null;
        $done = [];
        $errors = [];
        $requireClearance = app(FinanceSettings::class)->get($inst)['require_clearance'];
        foreach ($renewals as $r) {
            $name = $r->student->person->full_name;
            try {
                if ($r->status !== 'confirmed') {
                    throw new BusinessRuleException($r->status === 'pending' ? 'la familia aún no confirma' : 'su estado es «'.(Renewal::STATUSES[$r->status] ?? $r->status).'»', 'not_confirmed');
                }
                if ($r->promotion === 'pending') {
                    throw new BusinessRuleException('coordinación debe resolver la promoción pendiente', 'promotion_unresolved');
                }
                if ($requireClearance && ($debt = app(FinanceService::class)->overdueBalance($r->student_id)) > 0) {
                    throw new BusinessRuleException('no está a paz y salvo: saldo vencido de $ '.number_format($debt, 0, ',', '.'), 'not_cleared');
                }
                $group = $fixed ?? $this->pickGroup($groups, $r);
                if (! $group) {
                    throw new BusinessRuleException('no hay grupos con cupo en '.AcademicLevel::find($r->proposed_level_id)?->name, 'no_group');
                }
                if ($group->academic_level_id !== $r->proposed_level_id) {
                    throw new BusinessRuleException('el grupo '.$group->code.' no es del grado propuesto', 'wrong_level');
                }
                $e = $this->enrollments->enroll($r->student, $group);
                $r->fill(['status' => 'enrolled', 'enrollment_id' => $e->id])->save();
                $done[] = ['renewal_id' => $r->id, 'student' => $name, 'group' => $group->code, 'enrollment_id' => $e->id];
            } catch (BusinessRuleException $ex) {
                $errors[] = ['renewal_id' => $r->id, 'student' => $name, 'message' => Str::ucfirst($ex->getMessage())];
            }
        }

        return ['enrolled' => $done, 'errors' => $errors];
    }

    /** @param Collection<int, AcademicGroup> $groups */
    private function pickGroup(Collection $groups, Renewal $r): ?AcademicGroup
    {
        $candidates = $groups->where('academic_level_id', $r->proposed_level_id)
            ->map(fn (AcademicGroup $g) => ['g' => $g, 'free' => $g->capacity - $this->enrollments->enrolledCount($g)])
            ->filter(fn ($c) => $c['free'] > 0);
        $suffix = substr((string) $r->fromEnrollment?->group?->code, -2);
        $same = $candidates->first(fn ($c) => substr($c['g']->code, -2) === $suffix);

        return ($same ?? $candidates->sortByDesc('free')->first())['g'] ?? null;
    }

    private function assertSame(User $user, Renewal $r): void
    {
        abort_unless($r->institution_id === $user->institution_id, 404);
    }
}
