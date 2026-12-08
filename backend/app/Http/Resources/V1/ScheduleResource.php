<?php

namespace App\Http\Resources\V1;

use App\Models\Schedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Schedule */
class ScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $o = $this->offering;
        $teacher = $o->leadAssignment?->teacher;

        return [
            'id' => $this->id,
            'weekday' => $this->weekday,
            'start_time' => substr($this->start_time, 0, 5),
            'end_time' => substr($this->end_time, 0, 5),
            'minutes' => $this->minutes(),
            'valid_from' => $this->valid_from->toDateString(),
            'valid_to' => $this->valid_to->toDateString(),
            'is_override' => $this->is_override,
            'override_reason' => $this->override_reason,
            'offering_id' => $o->id,
            'subject' => ['id' => $o->subject->id, 'code' => $o->subject->code, 'name' => $o->subject->name],
            'group' => $o->group ? ['id' => $o->group->id, 'code' => $o->group->code, 'name' => $o->group->name] : null,
            'teacher' => $teacher ? ['id' => $teacher->id, 'name' => $teacher->person->full_name] : null,
            'classroom' => $this->classroom ? ['id' => $this->classroom->id, 'code' => $this->classroom->code, 'name' => $this->classroom->name] : null,
        ];
    }
}
