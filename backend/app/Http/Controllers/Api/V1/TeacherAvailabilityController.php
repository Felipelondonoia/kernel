<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\TeacherAvailabilityRequest;
use App\Models\AcademicPeriod;
use App\Models\Schedule;
use App\Models\Teacher;
use App\Models\TeacherAvailability;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Franjas semanales en las que el docente puede dictar clase. Sin franjas = sin restricción. */
class TeacherAvailabilityController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function show(Teacher $teacher): JsonResponse
    {
        Gate::authorize('view', $teacher);

        return response()->json(['data' => $this->payload($teacher)]);
    }

    public function update(TeacherAvailabilityRequest $request, Teacher $teacher): JsonResponse
    {
        DB::transaction(function () use ($request, $teacher) {
            $old = $this->blocks($teacher);
            $teacher->availabilities()->delete();
            foreach ($request->validated('blocks') as $b) {
                TeacherAvailability::create(['teacher_id' => $teacher->id, 'weekday' => $b['weekday'], 'start_time' => $b['start_time'], 'end_time' => $b['end_time']]);
            }
            $this->audit->log('teacher.availability_updated', $teacher, ['blocks' => $old], ['blocks' => $this->blocks($teacher)]);
        });

        return response()->json(['data' => $this->payload($teacher)]);
    }

    /** Incluye las clases ya programadas que quedan fuera de la disponibilidad (para reprogramarlas). */
    private function payload(Teacher $teacher): array
    {
        $blocks = TeacherAvailability::where('teacher_id', $teacher->id)->orderBy('weekday')->orderBy('start_time')->get();
        $period = AcademicPeriod::currentFor($teacher->institution_id);
        $outside = [];
        if ($blocks->isNotEmpty() && $period) {
            $classes = Schedule::query()->active()
                ->whereHas('offering', fn ($q) => $q->where('academic_period_id', $period->id)->where('status', 'active')
                    ->whereHas('leadAssignment', fn ($a) => $a->where('teacher_id', $teacher->id)))
                ->with(['offering.subject:id,name', 'offering.group:id,code'])->get();
            foreach ($classes as $c) {
                $covered = $blocks->contains(fn ($b) => $b->weekday === $c->weekday && $b->start_time <= $c->start_time && $b->end_time >= $c->end_time);
                if (! $covered) {
                    $outside[] = ['schedule_id' => $c->id, 'label' => "{$c->offering->subject->name} · {$c->offering->group?->code} · {$c->label()}"];
                }
            }
        }

        return ['blocks' => $this->blocks($teacher, $blocks), 'outside_availability' => $outside];
    }

    private function blocks(Teacher $teacher, $rows = null): array
    {
        return ($rows ?? TeacherAvailability::where('teacher_id', $teacher->id)->orderBy('weekday')->orderBy('start_time')->get())
            ->map(fn ($b) => ['weekday' => $b->weekday, 'start_time' => substr($b->start_time, 0, 5), 'end_time' => substr($b->end_time, 0, 5)])
            ->values()->all();
    }
}
