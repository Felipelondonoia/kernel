<?php

namespace App\Http\Resources\V1;

use App\Models\Classroom;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Classroom */
class ClassroomResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'classroom_type' => $this->classroom_type,
            'classroom_type_label' => Classroom::TYPES[$this->classroom_type] ?? $this->classroom_type,
            'capacity' => $this->capacity,
            'is_active' => $this->is_active,
            'campus' => ['id' => $this->campus->id, 'name' => $this->campus->name],
            'weekly_minutes' => $this->when(isset($this->resource->weekly_minutes), fn () => (int) $this->resource->weekly_minutes),
        ];
    }
}
