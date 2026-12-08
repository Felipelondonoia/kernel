<?php

namespace App\Http\Requests\V1;

use App\Models\Teacher;

class ListTeachersRequest extends ListRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Teacher::class);
    }

    protected function sortable(): array
    {
        return ['name', 'employee_code', 'hire_date'];
    }

    protected function filterRules(): array
    {
        return [
            'filter.status' => ['nullable', 'string', 'in:active,inactive,on_leave,retired'],
            'filter.subject_id' => ['nullable', 'integer'],
            'filter.campus_id' => ['nullable', 'integer'],
            'academic_period_id' => ['nullable', 'integer'],
        ];
    }
}
