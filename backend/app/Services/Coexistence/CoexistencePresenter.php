<?php

namespace App\Services\Coexistence;

use App\Models\CoexistenceCase;
use App\Models\CoexistenceCaseAction;
use App\Models\CoexistenceCaseStep;
use App\Models\CoexistenceCitation;
use App\Models\CoexistenceCommitment;
use App\Models\CoexistenceReferral;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Collection;

/** Representación JSON de los casos según el nivel de acceso (full, reporter, family). */
class CoexistencePresenter
{
    public function __construct(private readonly CoexistenceService $service) {}

    /** @param Collection<int, CoexistenceCase> $cases */
    public function list(User $user, Collection $cases): array
    {
        $cases->loadMissing(['students.person', 'responsible:id,name', 'steps']);
        $today = $cases->isEmpty() ? null : $this->service->today($cases->first()->institution_id)->toDateString();

        return $cases->map(function (CoexistenceCase $c) use ($user, $today) {
            $level = $this->service->access($user, $c);
            $pending = $c->steps->where('status', 'pending');
            $family = $level === 'family' ? $this->service->familyStudentIds($user, $c) : null;

            return [
                'id' => $c->id, 'code' => $c->code, 'situation_type' => $c->situation_type,
                'category' => $c->category, 'category_label' => CoexistenceCase::CATEGORIES[$c->category] ?? $c->category,
                'title' => $level === 'family' ? CoexistenceCase::CATEGORIES[$c->category] : $c->title,
                'status' => $c->status, 'status_label' => CoexistenceCase::STATUSES[$c->status],
                'occurred_on' => $c->occurred_on->toDateString(),
                'students' => $c->students->filter(fn ($s) => $family === null || in_array($s->id, $family, true))
                    ->map(fn ($s) => ['id' => $s->id, 'name' => $s->person->full_name, 'role' => $s->pivot->role])->values(),
                'responsible' => $c->responsible?->name,
                'steps_total' => $c->steps->count(),
                'steps_done' => $c->steps->where('status', '!=', 'pending')->count(),
                'overdue_steps' => $c->isClosed() ? 0 : $pending->filter(fn ($s) => $s->due_on->toDateString() < $today)->count(),
                'next_due_on' => $c->isClosed() ? null : $pending->min(fn ($s) => $s->due_on->toDateString()),
                'access' => $level,
            ];
        })->values()->all();
    }

    public function detail(User $user, CoexistenceCase $c): array
    {
        $level = $this->service->assertAccess($user, $c);
        $c->loadMissing(['students.person', 'responsible:id,name', 'reporter:id,name', 'sourceNote.session.offering.subject:id,name',
            'steps.responsible:id,name', 'steps.completer:id,name']);
        $today = $this->service->today($c->institution_id)->toDateString();
        $manage = $this->service->canManage($user, $c);
        $family = $level === 'family' ? $this->service->familyStudentIds($user, $c) : null;
        $groups = Enrollment::with('group:id,code')->whereIn('student_id', $c->students->pluck('id'))->where('status', 'enrolled')->get()->keyBy('student_id');
        $students = $c->students->filter(fn ($s) => $family === null || in_array($s->id, $family, true))->map(fn ($s) => [
            'id' => $s->id, 'name' => $s->person->full_name, 'code' => $s->student_code, 'group' => $groups[$s->id]->group->code ?? null,
            'role' => $s->pivot->role, 'role_label' => CoexistenceCase::STUDENT_ROLES[$s->pivot->role] ?? $s->pivot->role,
        ])->values();

        $base = [
            'id' => $c->id, 'code' => $c->code, 'access' => $level,
            'situation_type' => $c->situation_type, 'type_label' => CoexistenceCase::TYPES[$c->situation_type],
            'category' => $c->category, 'category_label' => CoexistenceCase::CATEGORIES[$c->category] ?? $c->category,
            'title' => $level === 'family' ? CoexistenceCase::CATEGORIES[$c->category] : $c->title,
            'occurred_on' => $c->occurred_on->toDateString(),
            'status' => $c->status, 'status_label' => CoexistenceCase::STATUSES[$c->status],
            'responsible' => $c->responsible ? ['id' => $c->responsible->id, 'name' => $c->responsible->name] : null,
            'students' => $students,
            'steps' => $c->steps->map(fn (CoexistenceCaseStep $s) => [
                'id' => $s->id, 'sequence' => $s->sequence, 'code' => $s->code, 'title' => $s->title,
                'guidance' => $level === 'full' ? $s->guidance : null,
                'responsible' => $s->responsible ? ['id' => $s->responsible->id, 'name' => $s->responsible->name] : null,
                'due_on' => $s->due_on->toDateString(), 'status' => $s->status, 'status_label' => CoexistenceCaseStep::STATUSES[$s->status],
                'notes' => $level === 'full' ? $s->notes : null,
                'completed_at' => $s->completed_at?->toIso8601String(), 'completed_by' => $level === 'family' ? null : $s->completer?->name,
                'overdue' => ! $c->isClosed() && $s->status === 'pending' && $s->due_on->toDateString() < $today,
            ])->values(),
        ];

        if ($level === 'family') {
            return [...$base,
                'citations' => $c->citations()->with(['student.person', 'guardian.person'])->whereIn('student_id', $family)->get()->map(fn ($x) => $this->citation($x))->values(),
                'commitments' => $c->commitments()->with('student.person')->where(fn ($q) => $q->whereIn('student_id', $family)->orWhere('party', 'institution'))
                    ->get()->map(fn ($x) => $this->commitment($x))->values(),
                'permissions' => ['manage' => false],
            ];
        }

        $base += [
            'description' => $c->description,
            'place' => $c->place,
            'reporter' => $c->reporter?->name,
            'reported_at' => $c->created_at->toIso8601String(),
            'source_note' => $c->sourceNote ? [
                'label' => $c->sourceNote->label(), 'date' => $c->sourceNote->session->session_date->toDateString(),
                'subject' => $c->sourceNote->session->offering->subject->name, 'session_id' => $c->sourceNote->class_session_id,
            ] : null,
        ];
        if ($level === 'reporter') {
            return [...$base, 'permissions' => ['manage' => false]];
        }

        $canSeeResponses = $user->can('coexistence.referrals');

        return [...$base,
            'closing_summary' => $c->closing_summary,
            'closed_at' => $c->closed_at?->toIso8601String(),
            'actions' => $c->actions()->with(['student.person', 'author:id,name'])->get()->map(fn (CoexistenceCaseAction $a) => [
                'id' => $a->id, 'type' => $a->type, 'summary' => $a->summary, 'body' => $a->body,
                'student' => $a->student?->person->full_name, 'author' => $a->author?->name, 'created_at' => $a->created_at->toIso8601String(),
            ])->values(),
            'citations' => $c->citations()->with(['student.person', 'guardian.person'])->get()->map(fn ($x) => $this->citation($x))->values(),
            'commitments' => $c->commitments()->with('student.person')->get()->map(fn ($x) => $this->commitment($x))->values(),
            'referrals' => $c->referrals()->with(['student.person', 'sender:id,name'])->get()->map(fn (CoexistenceReferral $r) => [
                ...$this->referral($r, $canSeeResponses),
                'can_respond' => $this->service->canRespondReferral($user, $r),
            ])->values(),
            'permissions' => ['manage' => $manage && ! $c->isClosed(), 'reopen' => $manage && $c->isClosed()],
            'options' => $manage ? [
                'managers' => $this->service->managers($c->institution_id),
                'guardians' => $c->students->mapWithKeys(fn ($s) => [$s->id => $this->service->guardiansOf($s)]),
            ] : null,
        ];
    }

    public function citation(CoexistenceCitation $x): array
    {
        return [
            'id' => $x->id, 'student' => ['id' => $x->student->id, 'name' => $x->student->person->full_name],
            'guardian' => $x->guardian?->person->full_name, 'scheduled_at' => $x->scheduled_at->format('Y-m-d\TH:i'),
            'place' => $x->place, 'reason' => $x->reason, 'status' => $x->status, 'status_label' => CoexistenceCitation::STATUSES[$x->status], 'outcome' => $x->outcome,
        ];
    }

    public function commitment(CoexistenceCommitment $x): array
    {
        return [
            'id' => $x->id, 'party' => $x->party, 'party_label' => CoexistenceCommitment::PARTIES[$x->party],
            'student' => $x->student ? ['id' => $x->student->id, 'name' => $x->student->person->full_name] : null,
            'description' => $x->description, 'due_on' => $x->due_on->toDateString(),
            'status' => $x->status, 'status_label' => CoexistenceCommitment::STATUSES[$x->status], 'review_notes' => $x->review_notes,
        ];
    }

    public function referral(CoexistenceReferral $r, bool $withResponse): array
    {
        return [
            'id' => $r->id, 'case_id' => $r->coexistence_case_id, 'student' => ['id' => $r->student->id, 'name' => $r->student->person->full_name],
            'destination' => $r->destination, 'destination_label' => CoexistenceReferral::DESTINATIONS[$r->destination],
            'reason' => $r->reason, 'status' => $r->status, 'status_label' => CoexistenceReferral::STATUSES[$r->status],
            // La respuesta de orientación es reservada; la de entidades externas la ve quien gestiona el caso.
            'response' => $withResponse || $r->destination !== 'orientacion' ? $r->response : null, 'has_response' => filled($r->response),
            'sent_by' => $r->sender?->name, 'created_at' => $r->created_at->toIso8601String(), 'responded_at' => $r->responded_at?->toIso8601String(),
        ];
    }
}
