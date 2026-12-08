<?php

namespace App\Http\Requests\V1;

use App\Models\AcademicGroup;

class ListGroupsRequest extends ListRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', AcademicGroup::class);
    }

    protected function sortable(): array
    {
        return ['code', 'name', 'capacity'];
    }

    protected function filterRules(): array
    {
        return [
            'filter.academic_period_id' => ['nullable', 'integer'],
            'filter.academic_level_id' => ['nullable', 'integer'],
            'filter.campus_id' => ['nullable', 'integer'],
            'filter.shift_id' => ['nullable', 'integer'],
            'filter.is_active' => ['nullable', 'boolean'],
            'filter.pending_teachers' => ['nullable', 'boolean'],
        ];
    }
}
