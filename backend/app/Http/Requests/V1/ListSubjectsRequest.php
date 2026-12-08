<?php

namespace App\Http\Requests\V1;

use App\Models\Subject;

class ListSubjectsRequest extends ListRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Subject::class);
    }

    protected function sortable(): array
    {
        return ['name', 'code', 'default_weekly_hours'];
    }

    protected function filterRules(): array
    {
        return [
            'filter.knowledge_area_id' => ['nullable', 'integer'],
            'filter.is_active' => ['nullable', 'boolean'],
        ];
    }
}
