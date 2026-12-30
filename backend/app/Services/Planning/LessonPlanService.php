<?php

namespace App\Services\Planning;

use App\Enums\RoleName;
use App\Exceptions\BusinessRuleException;
use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\Grade;
use App\Models\GradingScale;
use App\Models\LessonPlan;
use App\Models\LessonPlanEvent;
use App\Models\LessonPlanUnit;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use App\Services\Grading\GradebookService;
use App\Support\InstitutionContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Planeación por asignatura y corte. Las actividades del plan son las de la planilla (assessments):
 * lo que el docente planea aparece de inmediato en Calificaciones, sin copias que sincronizar.
 * Flujo: borrador → enviado → aprobado | devuelto. Editar un plan aprobado lo devuelve a borrador.
 */
class LessonPlanService
{
    /** Campos obligatorios para enviar a revisión. */
    private const REQUIRED = ['competencies' => 'las competencias', 'criteria' => 'los criterios de evaluación', 'evidences' => 'las evidencias de aprendizaje'];

    public function __construct(
        private readonly GradebookService $gradebook,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    // ── Acceso ───────────────────────────────────────────────────────────

    public function canEdit(User $user, SubjectOffering $offering): bool
    {
        return $user->can('planning.create')
            && InstitutionContext::sameInstitution($user, $offering->institution_id)
            && $this->gradebook->isLeadTeacher($user, $offering);
    }

    public function canView(User $user, SubjectOffering $offering): bool
    {
        return InstitutionContext::sameInstitution($user, $offering->institution_id)
            && ($user->can('planning.view') || $this->canEdit($user, $offering));
    }

    public function canReview(User $user, SubjectOffering $offering): bool
    {
        return $user->can('planning.review') && InstitutionContext::sameInstitution($user, $offering->institution_id);
    }

    private function assertView(User $user, SubjectOffering $offering): void
    {
        if (! $this->canView($user, $offering)) {
            throw new AuthorizationException('Solo puede consultar la planeación de las asignaturas que tiene asignadas.');
        }
    }

    private function assertEdit(User $user, SubjectOffering $offering, AssessmentPeriod $period): void
    {
        if (! $this->canEdit($user, $offering)) {
            throw new AuthorizationException('Solo el docente titular de la asignatura puede editar su planeación.');
        }
        $this->gradebook->assertSamePeriod($offering, $period);
        $offering->loadMissing('period');
        if ($period->isClosed() || $offering->period->isClosed()) {
            throw new BusinessRuleException("El {$period->name} está cerrado: su planeación ya no se puede modificar.", 'assessment_period_closed');
        }
    }

    // ── Consulta ─────────────────────────────────────────────────────────

    /**
     * Tablero: asignaturas visibles con el estado del plan en cada corte, y el detalle del corte elegido.
     *
     * @param  array{assessment_period_id?: int|null, status?: string|null, group_id?: int|null, teacher_id?: int|null, search?: string|null}  $filters
     */
    public function overview(User $user, int $academicPeriodId, array $filters): array
    {
        $inst = InstitutionContext::idFor($user);
        $all = $user->can('planning.view');
        $teacher = $user->teacherProfile();
        $cortes = AssessmentPeriod::where('academic_period_id', $academicPeriodId)->orderBy('sequence')->get();
        $current = $cortes->firstWhere('id', $filters['assessment_period_id'] ?? null)
            ?? $cortes->first(fn ($c) => ! $c->isClosed()) ?? $cortes->last();

        $offerings = SubjectOffering::with(['subject:id,code,name', 'group:id,code,name,academic_level_id', 'group.level:id,name', 'leadAssignment.teacher.person'])
            ->where('institution_id', $inst)->where('academic_period_id', $academicPeriodId)->where('status', 'active')->whereNotNull('academic_group_id')
            ->when(! $all, fn ($q) => $q->whereHas('leadAssignment', fn ($a) => $a->where('teacher_id', $teacher?->id ?? 0)))
            ->when($filters['group_id'] ?? null, fn ($q, $g) => $q->where('academic_group_id', $g))
            ->when($filters['teacher_id'] ?? null, fn ($q, $t) => $q->whereHas('leadAssignment', fn ($a) => $a->where('teacher_id', $t)))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->whereHas('subject', fn ($x) => $x->where('name', 'like', "%{$s}%"))
                ->orWhereHas('leadAssignment.teacher.person', fn ($x) => $x->whereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$s}%"]))))
            ->get()
            ->sortBy(fn ($o) => [strlen($o->group->code), $o->group->code, $o->subject->name])->values();

        $ids = $offerings->pluck('id');
        $plans = LessonPlan::whereIn('subject_offering_id', $ids)->withCount('units')->get()
            ->keyBy(fn ($p) => $p->subject_offering_id.':'.$p->assessment_period_id);
        $weights = $current ? Assessment::whereIn('subject_offering_id', $ids)->where('assessment_period_id', $current->id)
            ->groupBy('subject_offering_id')->selectRaw('subject_offering_id, SUM(weight) w, COUNT(*) n')->get()->keyBy('subject_offering_id') : collect();

        $rows = $offerings->map(function (SubjectOffering $o) use ($plans, $cortes, $current, $weights) {
            $plan = $current ? $plans->get($o->id.':'.$current->id) : null;

            return [
                'offering' => $this->gradebook->offeringInfo($o),
                'statuses' => $cortes->mapWithKeys(fn ($c) => [$c->id => $plans->get($o->id.':'.$c->id)?->status ?? 'none'])->all(),
                'plan' => $plan ? [
                    'id' => $plan->id, 'status' => $plan->status, 'units' => $plan->units_count,
                    'submitted_at' => $plan->submitted_at?->toIso8601String(), 'updated_at' => $plan->updated_at->toIso8601String(),
                ] : null,
                'activities' => ['count' => (int) ($weights[$o->id]->n ?? 0), 'weight' => round((float) ($weights[$o->id]->w ?? 0), 2)],
            ];
        });

        $counts = ['none' => 0, 'draft' => 0, 'submitted' => 0, 'approved' => 0, 'returned' => 0];
        foreach ($rows as $r) {
            $counts[$r['plan']['status'] ?? 'none']++;
        }
        if ($status = $filters['status'] ?? null) {
            $rows = $rows->filter(fn ($r) => ($r['plan']['status'] ?? 'none') === $status)->values();
        }

        return [
            'assessment_periods' => $cortes->map(fn ($c) => $this->gradebook->periodInfo($c))->values(),
            'assessment_period_id' => $current?->id,
            'counts' => $counts,
            'rows' => $rows->values(),
            'can_review' => $user->can('planning.review'),
            'all' => $all,
        ];
    }

    /** Plan de la asignatura en el corte (o null si no existe), con sus actividades y lo que falta para enviarlo. */
    public function show(User $user, SubjectOffering $offering, AssessmentPeriod $period): array
    {
        $this->assertView($user, $offering);
        $this->gradebook->assertSamePeriod($offering, $period);
        $offering->loadMissing(['subject', 'group.level', 'leadAssignment.teacher.person', 'period']);
        $plan = LessonPlan::with(['units.resources', 'events.user:id,name', 'reviewer:id,name', 'editor:id,name'])
            ->where('subject_offering_id', $offering->id)->where('assessment_period_id', $period->id)->first();
        $scale = GradingScale::defaultFor($offering->institution_id);
        $activities = $this->activities($offering, $period);
        $closed = $period->isClosed() || $offering->period->isClosed();
        $canEdit = $this->canEdit($user, $offering) && ! $closed;

        return [
            'offering' => $this->gradebook->offeringInfo($offering),
            'assessment_period' => $this->gradebook->periodInfo($period),
            'assessment_periods' => AssessmentPeriod::where('academic_period_id', $offering->academic_period_id)->orderBy('sequence')->get()
                ->map(fn ($p) => $this->gradebook->periodInfo($p))->values(),
            'plan' => $plan ? $this->planInfo($plan, $scale) : null,
            'levels' => $scale->levels->map(fn ($l) => ['name' => $l->name, 'min_score' => $l->min_score, 'max_score' => $l->max_score])->values(),
            'activities' => $activities,
            'weight_total' => round($activities->sum('weight'), 2),
            'missing' => $plan ? $this->missing($plan, $activities, $scale) : [],
            'can_edit' => $canEdit,
            'can_review' => $this->canReview($user, $offering) && $plan?->status === 'submitted',
            'closed' => $closed,
        ];
    }

    /** Planes de la misma asignatura (cualquier grupo, corte o año) que se pueden copiar. */
    public function copySources(User $user, SubjectOffering $offering, AssessmentPeriod $period): Collection
    {
        if (! $this->canEdit($user, $offering)) {
            throw new AuthorizationException('Solo el docente titular de la asignatura puede copiar planes en ella.');
        }

        return LessonPlan::with(['offering.group:id,code', 'offering.leadAssignment.teacher.person', 'assessmentPeriod:id,name,academic_period_id', 'assessmentPeriod.academicPeriod:id,name'])
            ->withCount('units')
            ->where('institution_id', $offering->institution_id)
            ->whereHas('offering', fn ($q) => $q->where('subject_id', $offering->subject_id))
            ->where(fn ($q) => $q->where('subject_offering_id', '!=', $offering->id)->orWhere('assessment_period_id', '!=', $period->id))
            ->get()
            ->sortBy([fn ($a, $b) => ($b->offering->academic_period_id <=> $a->offering->academic_period_id) ?: ($a->offering->group?->code <=> $b->offering->group?->code)])
            ->map(fn (LessonPlan $p) => [
                'id' => $p->id,
                'group' => $p->offering->group?->code,
                'period' => $p->assessmentPeriod->name,
                'year' => $p->assessmentPeriod->academicPeriod?->name,
                'teacher' => $p->offering->leadAssignment?->teacher?->person->full_name,
                'status' => $p->status,
                'units' => $p->units_count,
                'activities' => Assessment::where('subject_offering_id', $p->subject_offering_id)->where('assessment_period_id', $p->assessment_period_id)->count(),
                'same_group' => $p->subject_offering_id === $offering->id,
            ])->values();
    }

    // ── Edición ──────────────────────────────────────────────────────────

    public function create(User $user, SubjectOffering $offering, AssessmentPeriod $period): LessonPlan
    {
        $this->assertEdit($user, $offering, $period);

        return DB::transaction(function () use ($user, $offering, $period) {
            $this->assertNoPlan($offering, $period);
            $levels = GradingScale::defaultFor($offering->institution_id)->levels->mapWithKeys(fn ($l) => [$l->name => ''])->all();
            $plan = LessonPlan::create([
                'institution_id' => $offering->institution_id, 'subject_offering_id' => $offering->id, 'assessment_period_id' => $period->id,
                'status' => 'draft', 'performance_levels' => $levels, 'created_by' => $user->id, 'updated_by' => $user->id,
            ]);
            $this->event($plan, $user, 'created');
            $this->audit->log('lesson_plan.created', $plan, [], ['subject_offering_id' => $offering->id, 'assessment_period_id' => $period->id]);

            return $plan;
        });
    }

    /**
     * Crea el plan copiando otro: contenido, unidades (con fechas corridas al nuevo corte) y, si se pide, las actividades.
     */
    public function copy(User $user, SubjectOffering $offering, AssessmentPeriod $period, LessonPlan $source, bool $withActivities): LessonPlan
    {
        $this->assertEdit($user, $offering, $period);
        $source->loadMissing(['offering', 'assessmentPeriod', 'units']);
        if ($source->institution_id !== $offering->institution_id || $source->offering->subject_id !== $offering->subject_id) {
            throw new BusinessRuleException('Solo se pueden copiar planes de la misma asignatura.', 'copy_other_subject');
        }

        return DB::transaction(function () use ($user, $offering, $period, $source, $withActivities) {
            SubjectOffering::whereKey($offering->id)->lockForUpdate()->first();
            $this->assertNoPlan($offering, $period);
            $plan = LessonPlan::create([
                ...Arr::only($source->getAttributes(), array_diff(LessonPlan::CONTENT, ['performance_levels'])),
                'performance_levels' => $source->performance_levels,
                'institution_id' => $offering->institution_id, 'subject_offering_id' => $offering->id, 'assessment_period_id' => $period->id,
                'status' => 'draft', 'copied_from_id' => $source->id, 'created_by' => $user->id, 'updated_by' => $user->id,
            ]);

            // Las fechas se corren según el inicio de cada corte y se ajustan para no salirse del nuevo.
            $shift = CarbonImmutable::parse($source->assessmentPeriod->starts_on)->diffInDays(CarbonImmutable::parse($period->starts_on), false);
            $start = CarbonImmutable::parse($period->starts_on);
            $end = CarbonImmutable::parse($period->ends_on);
            $clamp = fn ($d) => $d === null ? null : CarbonImmutable::parse($d)->addDays((int) $shift)->max($start)->min($end);
            $unitMap = [];
            foreach ($source->units as $i => $u) {
                $unitMap[$u->id] = LessonPlanUnit::create([
                    'lesson_plan_id' => $plan->id, 'title' => $u->title, 'topics' => $u->topics, 'position' => $i,
                    'starts_on' => $clamp($u->starts_on), 'ends_on' => $clamp($u->ends_on),
                ])->id;
            }

            $copied = 0;
            if ($withActivities) {
                $items = Assessment::where('subject_offering_id', $source->subject_offering_id)->where('assessment_period_id', $source->assessment_period_id)
                    ->orderBy('position')->orderBy('id')->get();
                $existing = (float) Assessment::where('subject_offering_id', $offering->id)->where('assessment_period_id', $period->id)->sum('weight');
                if ($existing + $items->sum('weight') > 100.001) {
                    throw new BusinessRuleException(sprintf('La planilla de este corte ya tiene %s %% asignado; las actividades del plan suman %s %%. Copie el plan sin actividades o ajuste los porcentajes.',
                        $this->fmt($existing), $this->fmt($items->sum('weight'))), 'weights_exceed');
                }
                $pos = (int) Assessment::where('subject_offering_id', $offering->id)->where('assessment_period_id', $period->id)->max('position');
                foreach ($items as $a) {
                    Assessment::create([
                        'institution_id' => $offering->institution_id, 'subject_offering_id' => $offering->id, 'assessment_period_id' => $period->id,
                        'lesson_plan_unit_id' => $unitMap[$a->lesson_plan_unit_id] ?? null,
                        'title' => $a->title, 'description' => $a->description, 'category' => $a->category, 'weight' => $a->weight,
                        'due_date' => $clamp($a->due_date), 'position' => ++$pos, 'created_by' => $user->id,
                    ]);
                    $copied++;
                }
            }
            $this->event($plan, $user, 'copied', "Desde {$source->offering->group?->code} · {$source->assessmentPeriod->name}".($copied ? ", con {$copied} actividades" : ''));
            $this->audit->log('lesson_plan.copied', $plan, [], ['copied_from_id' => $source->id, 'activities' => $copied]);

            return $plan;
        });
    }

    /**
     * Guarda el contenido y las unidades. Las unidades se envían completas: las que no vienen se eliminan.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, LessonPlan $plan, array $data): LessonPlan
    {
        $plan->loadMissing(['offering', 'assessmentPeriod']);
        $this->assertEdit($user, $plan->offering, $plan->assessmentPeriod);
        if ($plan->status === 'submitted') {
            throw new BusinessRuleException('El plan está en revisión. Retírelo de revisión para editarlo.', 'plan_submitted');
        }
        $period = $plan->assessmentPeriod;

        return DB::transaction(function () use ($user, $plan, $data, $period) {
            $content = Arr::only($data, LessonPlan::CONTENT);
            if (array_key_exists('performance_levels', $content)) {
                $allowed = GradingScale::defaultFor($plan->institution_id)->levels->pluck('name')->all();
                $content['performance_levels'] = collect($allowed)->mapWithKeys(fn ($n) => [$n => trim((string) ($content['performance_levels'][$n] ?? ''))])->all();
            }
            $plan->fill($content);

            if (array_key_exists('units', $data)) {
                $keep = [];
                foreach (array_values($data['units']) as $i => $u) {
                    $from = CarbonImmutable::parse($u['starts_on']);
                    $to = CarbonImmutable::parse($u['ends_on']);
                    if ($from->lt($period->starts_on) || $to->gt($period->ends_on)) {
                        throw new BusinessRuleException(sprintf('La unidad «%s» debe quedar entre %s y %s, las fechas del %s.', $u['title'],
                            $period->starts_on->format('d/m/Y'), $period->ends_on->format('d/m/Y'), $period->name), 'unit_out_of_period', 422, ['field' => "units.{$i}.starts_on"]);
                    }
                    $attrs = ['title' => $u['title'], 'topics' => $u['topics'] ?? null, 'starts_on' => $from->toDateString(), 'ends_on' => $to->toDateString(), 'position' => $i];
                    $unit = ! empty($u['id']) ? $plan->units()->whereKey($u['id'])->first() : null;
                    if (! empty($u['id']) && ! $unit) {
                        throw new BusinessRuleException('Una de las unidades no pertenece a este plan.', 'unit_mismatch');
                    }
                    $unit ? $unit->fill($attrs)->save() : $unit = $plan->units()->create($attrs);
                    $keep[] = $unit->id;
                }
                $plan->units()->whereNotIn('id', $keep)->delete();
            }

            $wasApproved = $plan->status === 'approved';
            if ($wasApproved) {
                $plan->status = 'draft';
            }
            $plan->updated_by = $user->id;
            $plan->updated_at = now();
            $plan->save();
            if ($wasApproved) {
                $this->event($plan, $user, 'reopened', 'Se modificó un plan aprobado: debe enviarse de nuevo.');
            }
            $this->audit->log('lesson_plan.updated', $plan, [], ['fields' => array_keys($content), 'units' => isset($data['units']) ? count($data['units']) : null, 'reopened' => $wasApproved]);

            return $plan->refresh();
        });
    }

    // ── Flujo de revisión ────────────────────────────────────────────────

    public function submit(User $user, LessonPlan $plan): LessonPlan
    {
        $plan->loadMissing(['offering.subject', 'offering.group', 'assessmentPeriod', 'units']);
        $this->assertEdit($user, $plan->offering, $plan->assessmentPeriod);
        if ($plan->status === 'submitted') {
            throw new BusinessRuleException('El plan ya está en revisión.', 'plan_submitted');
        }
        if ($plan->status === 'approved') {
            throw new BusinessRuleException('El plan ya está aprobado.', 'plan_approved');
        }
        $missing = $this->missing($plan, $this->activities($plan->offering, $plan->assessmentPeriod), GradingScale::defaultFor($plan->institution_id));
        if ($missing) {
            throw new BusinessRuleException('Para enviar el plan falta completar: '.implode('; ', $missing).'.', 'plan_incomplete', 422, ['missing' => $missing]);
        }

        DB::transaction(function () use ($user, $plan) {
            $plan->forceFill(['status' => 'submitted', 'submitted_at' => now(), 'updated_by' => $user->id])->save();
            $this->event($plan, $user, 'submitted');
            $this->audit->log('lesson_plan.submitted', $plan, [], ['status' => 'submitted']);
        });

        $this->notifications->safely(function () use ($plan, $user) {
            $reviewers = User::active()->role(RoleName::AcademicCoordinator->value)->where('institution_id', $plan->institution_id)->pluck('id');
            $o = $plan->offering;
            $this->notifications->notify($plan->institution_id, $reviewers, 'plan', "Planeación para revisar: {$o->subject->name} · {$o->group?->code}",
                "{$user->name} envió el plan del {$plan->assessmentPeriod->name}.", $this->url($plan), null, "plan-submitted:{$plan->id}");
        });

        return $plan;
    }

    /** El docente retira de revisión un plan enviado para seguir editándolo. */
    public function withdraw(User $user, LessonPlan $plan): LessonPlan
    {
        $plan->loadMissing(['offering', 'assessmentPeriod']);
        $this->assertEdit($user, $plan->offering, $plan->assessmentPeriod);
        if ($plan->status !== 'submitted') {
            throw new BusinessRuleException('Solo se puede retirar un plan que esté en revisión.', 'plan_not_submitted');
        }
        DB::transaction(function () use ($user, $plan) {
            $plan->forceFill(['status' => 'draft', 'updated_by' => $user->id])->save();
            $this->event($plan, $user, 'reopened', 'Retiró el plan de revisión.');
            $this->audit->log('lesson_plan.withdrawn', $plan, ['status' => 'submitted'], ['status' => 'draft']);
        });

        return $plan;
    }

    public function review(User $user, LessonPlan $plan, bool $approve, ?string $comment): LessonPlan
    {
        $plan->loadMissing(['offering.subject', 'offering.group', 'offering.leadAssignment.teacher', 'assessmentPeriod']);
        if (! $this->canReview($user, $plan->offering)) {
            throw new AuthorizationException('No tiene permiso para revisar planeaciones.');
        }
        if ($plan->status !== 'submitted') {
            throw new BusinessRuleException('Solo se revisan planes enviados.', 'plan_not_submitted');
        }
        $comment = $comment !== null ? trim($comment) : null;
        if (! $approve && mb_strlen((string) $comment) < 10) {
            throw new BusinessRuleException('Para devolver el plan escriba una observación de al menos 10 caracteres.', 'comment_required', 422, ['field' => 'comment']);
        }
        $status = $approve ? 'approved' : 'returned';

        DB::transaction(function () use ($user, $plan, $status, $comment) {
            $plan->forceFill(['status' => $status, 'reviewed_at' => now(), 'reviewed_by' => $user->id, 'review_comment' => $comment ?: null])->save();
            $this->event($plan, $user, $status, $comment ?: null);
            $this->audit->log("lesson_plan.{$status}", $plan, ['status' => 'submitted'], ['status' => $status]);
        });

        $this->notifications->safely(function () use ($plan, $approve, $comment) {
            $teacher = $plan->offering->leadAssignment?->teacher;
            $users = $teacher ? User::active()->where('person_id', $teacher->person_id)->pluck('id') : collect();
            $o = $plan->offering;
            $this->notifications->notify($plan->institution_id, $users, 'plan',
                ($approve ? 'Planeación aprobada: ' : 'Planeación devuelta: ')."{$o->subject->name} · {$o->group?->code}",
                $approve ? "Coordinación aprobó el plan del {$plan->assessmentPeriod->name}." : $comment, $this->url($plan), null, "plan-review:{$plan->id}");
        });

        return $plan;
    }

    // ── Apoyos ───────────────────────────────────────────────────────────

    /** La unidad indicada debe ser del plan de la misma asignatura y corte que la actividad. */
    public function assertUnitFits(?int $unitId, int $offeringId, int $periodId): void
    {
        if ($unitId === null) {
            return;
        }
        $ok = LessonPlanUnit::whereKey($unitId)->whereHas('plan', fn ($q) => $q->where('subject_offering_id', $offeringId)->where('assessment_period_id', $periodId))->exists();
        if (! $ok) {
            throw new BusinessRuleException('La unidad elegida no pertenece al plan de esta asignatura y corte.', 'unit_mismatch', 422, ['field' => 'lesson_plan_unit_id']);
        }
    }

    /** Unidades planeadas que cubren una fecha (para sugerir el tema en el diario de clase). */
    public function unitsOn(int $offeringId, string $date): Collection
    {
        return LessonPlanUnit::whereHas('plan', fn ($q) => $q->where('subject_offering_id', $offeringId))
            ->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)
            ->orderBy('starts_on')->get(['id', 'title', 'topics']);
    }

    private function activities(SubjectOffering $offering, AssessmentPeriod $period): Collection
    {
        $items = Assessment::where('subject_offering_id', $offering->id)->where('assessment_period_id', $period->id)->orderBy('position')->orderBy('id')->get();
        $graded = Grade::whereIn('assessment_id', $items->pluck('id'))->whereNotNull('score')->groupBy('assessment_id')
            ->selectRaw('assessment_id, COUNT(*) n')->pluck('n', 'assessment_id');

        return $items->map(fn (Assessment $a) => [
            'id' => $a->id, 'title' => $a->title, 'description' => $a->description, 'category' => $a->category, 'weight' => (float) $a->weight,
            'due_date' => $a->due_date?->toDateString(), 'lesson_plan_unit_id' => $a->lesson_plan_unit_id, 'graded_count' => (int) ($graded[$a->id] ?? 0),
        ])->values();
    }

    /** @return list<string> lo que falta para enviar el plan */
    private function missing(LessonPlan $plan, Collection $activities, GradingScale $scale): array
    {
        $out = [];
        foreach (self::REQUIRED as $field => $label) {
            if (trim((string) $plan->{$field}) === '') {
                $out[] = $label;
            }
        }
        if ($plan->units()->count() === 0) {
            $out[] = 'al menos una unidad o tema';
        }
        $levels = $plan->performance_levels ?? [];
        $empty = $scale->levels->filter(fn ($l) => trim((string) ($levels[$l->name] ?? '')) === '')->pluck('name');
        if ($empty->isNotEmpty()) {
            $out[] = 'la descripción del desempeño '.$empty->map(fn ($n) => mb_strtolower($n))->join(', ', ' y ');
        }
        $total = round((float) $activities->sum('weight'), 2);
        if (abs($total - 100) > 0.001) {
            $out[] = sprintf('actividades que sumen 100 %% (van %s %%)', $this->fmt($total));
        }

        return $out;
    }

    private function planInfo(LessonPlan $plan, GradingScale $scale): array
    {
        $levels = $plan->performance_levels ?? [];

        return [
            'id' => $plan->id,
            'status' => $plan->status,
            ...collect(array_diff(LessonPlan::CONTENT, ['performance_levels']))->mapWithKeys(fn ($f) => [$f => $plan->{$f}])->all(),
            'performance_levels' => $scale->levels->mapWithKeys(fn ($l) => [$l->name => (string) ($levels[$l->name] ?? '')])->all(),
            'units' => $plan->units->map(fn (LessonPlanUnit $u) => [
                'id' => $u->id, 'title' => $u->title, 'topics' => $u->topics,
                'starts_on' => $u->starts_on->toDateString(), 'ends_on' => $u->ends_on->toDateString(),
                'resources' => $u->resources->whereNull('removed_at')->map(fn ($r) => ['id' => $r->id, 'title' => $r->title, 'kind' => $r->kind,
                    'format' => $r->format(), 'url' => $r->kind === 'link' ? $r->url : null, 'file_name' => $r->file_name])->values(),
            ])->values(),
            'submitted_at' => $plan->submitted_at?->toIso8601String(),
            'reviewed_at' => $plan->reviewed_at?->toIso8601String(),
            'reviewer' => $plan->reviewer?->name,
            'review_comment' => $plan->review_comment,
            'updated_at' => $plan->updated_at->toIso8601String(),
            'updated_by' => $plan->editor?->name,
            'events' => $plan->events->map(fn (LessonPlanEvent $e) => [
                'action' => $e->action, 'label' => LessonPlanEvent::ACTIONS[$e->action] ?? $e->action, 'comment' => $e->comment,
                'user' => $e->user?->name, 'at' => $e->created_at->toIso8601String(),
            ])->values(),
        ];
    }

    private function assertNoPlan(SubjectOffering $offering, AssessmentPeriod $period): void
    {
        if (LessonPlan::where('subject_offering_id', $offering->id)->where('assessment_period_id', $period->id)->exists()) {
            throw new BusinessRuleException("La asignatura ya tiene plan para el {$period->name}.", 'plan_exists', 409);
        }
    }

    private function event(LessonPlan $plan, User $user, string $action, ?string $comment = null): void
    {
        LessonPlanEvent::create(['lesson_plan_id' => $plan->id, 'action' => $action, 'comment' => $comment, 'user_id' => $user->id, 'created_at' => now()]);
    }

    private function url(LessonPlan $plan): string
    {
        return "/planeacion/{$plan->subject_offering_id}/{$plan->assessment_period_id}";
    }

    private function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
    }
}
