<?php

namespace App\Http\Resources\V1;

use App\Models\AcademicGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AcademicGroup */
class GroupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'capacity' => $this->capacity,
            'is_active' => $this->is_active,
            'academic_period' => ['id' => $this->period->id, 'name' => $this->period->name, 'status' => $this->period->status->value, 'is_closed' => $this->period->isClosed()],
            'academic_level' => ['id' => $this->level->id, 'name' => $this->level->name, 'program' => $this->level->program->name],
            'campus' => ['id' => $this->campus->id, 'name' => $this->campus->name],
            'shift' => ['id' => $this->shift->id, 'name' => $this->shift->name],
            'classroom' => $this->classroom ? ['id' => $this->classroom->id, 'name' => $this->classroom->name] : null,
            'homeroom_teacher' => $this->homeroomTeacher ? ['id' => $this->homeroomTeacher->id, 'name' => $this->homeroomTeacher->person->full_name] : null,
            'subjects_count' => $this->whenCounted('activeOfferings', fn () => (int) $this->active_offerings_count),
            'pending_teachers_count' => $this->whenCounted('pendingOfferings', fn () => (int) $this->pending_offerings_count),
            'weekly_hours' => $this->when(isset($this->resource->weekly_hours_sum), fn () => (float) $this->resource->weekly_hours_sum),
            'offerings' => OfferingResource::collection($this->whenLoaded('activeOfferings')),
        ];
    }
}
