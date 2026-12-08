<?php

namespace App\Http\Requests\V1;

class AddGroupSubjectsRequest extends InstitutionScopedRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageSubjects', $this->route('group'));
    }

    public function rules(): array
    {
        return [
            'subjects' => ['required', 'array', 'min:1'],
            'subjects.*.subject_id' => ['required', 'integer', 'distinct', $this->existsInInstitution('subjects')],
            'subjects.*.weekly_hours' => ['nullable', 'numeric', 'min:0.5', 'max:40'],
        ];
    }
}
