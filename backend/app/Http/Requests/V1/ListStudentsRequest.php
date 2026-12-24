<?php

namespace App\Http\Requests\V1;

use App\Models\Student;

class ListStudentsRequest extends ListRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Student::class);
    }

    protected function sortable(): array
    {
        return ['name', 'student_code', 'group'];
    }

    protected function filterRules(): array
    {
        return [
            'filter.status' => ['nullable', 'string', 'in:active,withdrawn,graduated,inactive'],
            'filter.group_id' => ['nullable', 'integer'],
            'filter.level_id' => ['nullable', 'integer'],
            'filter.enrollment' => ['nullable', 'string', 'in:enrolled,not_enrolled'],
            'academic_period_id' => ['nullable', 'integer'],
        ];
    }
}
