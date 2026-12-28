<?php

namespace App\Services\Admissions;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\AssessmentPeriod;
use App\Models\SubjectOffering;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Prepara el año destino copiando la estructura del año en curso: grupos, asignaturas, cortes y, si se pide, docentes. */
class YearSetupService
{
    public function __construct(private readonly AdmissionContext $ctx, private readonly AuditLogger $audit) {}

    /** Estado de la preparación del año destino. */
    public function status(int $inst): array
    {
        $source = $this->ctx->source($inst);
        $target = $this->ctx->target($inst);
        if (! $target) {
            return ['source' => $source ? $this->period($source) : null, 'target' => null, 'ready' => false];
        }
        $groups = AcademicGroup::where('academic_period_id', $target->id)->count();
        $offerings = SubjectOffering::where('academic_period_id', $target->id)->count();
        $assigned = SubjectOffering::where('academic_period_id', $target->id)->whereHas('leadAssignment')->count();

        return [
            'source' => $source ? $this->period($source) : null,
            'target' => $this->period($target),
            'groups' => $groups, 'offerings' => $offerings, 'assigned' => $assigned,
            'cortes' => AssessmentPeriod::where('academic_period_id', $target->id)->count(),
            'source_groups' => $source ? AcademicGroup::where('academic_period_id', $source->id)->where('is_active', true)->count() : 0,
            'ready' => $groups > 0,
        ];
    }

    /**
     * Copia lo que falte (no duplica): los grupos que ya existen en el año destino se conservan tal como están.
     *
     * @return array{groups: int, offerings: int, assignments: int, cortes: int}
     */
    public function copy(User $user, bool $withTeachers): array
    {
        $inst = $user->institution_id;
        $source = $this->ctx->source($inst);
        $target = $this->ctx->target($inst);
        if (! $source || ! $target) {
            throw new BusinessRuleException('Cree primero el año lectivo siguiente en la estructura institucional.', 'no_target_period');
        }

        $result = DB::transaction(function () use ($inst, $source, $target, $withTeachers, $user) {
            $made = ['groups' => 0, 'offerings' => 0, 'assignments' => 0, 'cortes' => 0];
            $existing = AcademicGroup::where('academic_period_id', $target->id)->get()->keyBy(fn ($g) => $g->campus_id.'|'.$g->code);
            $groups = AcademicGroup::with(['offerings' => fn ($q) => $q->where('status', 'active')->with('leadAssignment')])
                ->where('academic_period_id', $source->id)->where('is_active', true)->get();
            foreach ($groups as $g) {
                if ($existing->has($g->campus_id.'|'.$g->code)) {
                    continue;
                }
                $new = AcademicGroup::create([
                    ...$g->only(['institution_id', 'academic_level_id', 'campus_id', 'shift_id', 'classroom_id', 'code', 'name', 'capacity']),
                    'academic_period_id' => $target->id, 'homeroom_teacher_id' => $withTeachers ? $g->homeroom_teacher_id : null, 'is_active' => true,
                ]);
                $made['groups']++;
                foreach ($g->offerings as $o) {
                    $no = SubjectOffering::create(['institution_id' => $inst, 'academic_period_id' => $target->id, 'subject_id' => $o->subject_id,
                        'academic_group_id' => $new->id, 'weekly_hours' => $o->weekly_hours, 'status' => 'active']);
                    $made['offerings']++;
                    if ($withTeachers && $o->leadAssignment) {
                        TeachingAssignment::create(['subject_offering_id' => $no->id, 'teacher_id' => $o->leadAssignment->teacher_id, 'role' => 'lead',
                            'starts_on' => $target->starts_on->toDateString(), 'assigned_hours' => $o->weekly_hours, 'status' => 'active', 'assigned_by' => $user->id]);
                        $made['assignments']++;
                    }
                }
            }
            // Cortes: mismos nombres y pesos, corridos al calendario del año destino (mismo día de la semana).
            if (! AssessmentPeriod::where('academic_period_id', $target->id)->exists()) {
                $shift = (int) Carbon::parse($source->starts_on)->diffInDays(Carbon::parse($target->starts_on));
                $shift -= $shift % 7;
                foreach (AssessmentPeriod::where('academic_period_id', $source->id)->orderBy('sequence')->get() as $c) {
                    AssessmentPeriod::create(['institution_id' => $inst, 'academic_period_id' => $target->id, 'name' => $c->name, 'sequence' => $c->sequence,
                        'weight' => $c->weight, 'starts_on' => $c->starts_on->copy()->addDays($shift), 'ends_on' => $c->ends_on->copy()->addDays($shift), 'status' => 'open']);
                    $made['cortes']++;
                }
            }

            return $made;
        });
        $this->audit->log('admissions.year_prepared', $target, [], [...$result, 'with_teachers' => $withTeachers]);

        return $result;
    }

    private function period(AcademicPeriod $p): array
    {
        return ['id' => $p->id, 'name' => $p->name, 'starts_on' => $p->starts_on->toDateString(), 'ends_on' => $p->ends_on->toDateString(), 'status' => $p->status->value];
    }
}
