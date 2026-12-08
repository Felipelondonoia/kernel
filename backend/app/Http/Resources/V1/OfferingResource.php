<?php

namespace App\Http\Resources\V1;

use App\Models\SubjectOffering;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SubjectOffering */
class OfferingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $lead = $this->leadAssignment;

        return [
            'id' => $this->id,
            'subject' => [
                'id' => $this->subject->id,
                'code' => $this->subject->code,
                'name' => $this->subject->name,
                'area' => $this->subject->relationLoaded('area') ? $this->subject->area?->name : null,
            ],
            'weekly_hours' => (float) $this->weekly_hours,
            'status' => $this->status,
            'scheduled_minutes' => $this->whenLoaded('schedules', fn () => $this->schedules->sum(fn ($s) => $s->minutes())),
            'teacher' => $lead ? [
                'id' => $lead->teacher->id,
                'name' => $lead->teacher->person->full_name,
                'assigned_since' => $lead->starts_on->toDateString(),
                'assignment_id' => $lead->id,
            ] : null,
        ];
    }
}
