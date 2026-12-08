<?php

namespace App\Http\Resources\V1;

use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Subject */
class SubjectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'knowledge_area' => $this->whenLoaded('area', fn () => $this->area ? ['id' => $this->area->id, 'name' => $this->area->name] : null),
            'default_weekly_hours' => (float) $this->default_weekly_hours,
            'default_credits' => $this->default_credits,
            'is_active' => $this->is_active,
            'teachers_count' => $this->whenCounted('teachers'),
        ];
    }
}
