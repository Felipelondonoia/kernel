<?php

namespace App\Http\Requests\V1;

class AssignTeacherRequest extends InstitutionScopedRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('assignTeacher', $this->route('offering'));
    }

    public function rules(): array
    {
        return ['teacher_id' => ['required', 'integer', $this->existsInInstitution('teachers')]];
    }

    public function messages(): array
    {
        return ['teacher_id.exists' => 'El docente no existe en la institución.'];
    }
}
