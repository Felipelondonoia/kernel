<?php

namespace App\Http\Requests\V1;

use App\Models\Subject;
use Illuminate\Validation\Rule;

class SaveSubjectRequest extends InstitutionScopedRequest
{
    public function authorize(): bool
    {
        $subject = $this->route('subject');

        return $subject instanceof Subject ? $this->user()->can('update', $subject) : $this->user()->can('create', Subject::class);
    }

    public function rules(): array
    {
        $subject = $this->route('subject');
        $req = $subject instanceof Subject ? 'sometimes' : 'required';

        return [
            'code' => [$req, 'string', 'max:30', 'regex:/^[A-Z0-9_\-]+$/',
                Rule::unique('subjects', 'code')->where('institution_id', $this->institutionId())->ignore($subject?->id)],
            'name' => [$req, 'string', 'max:150'],
            'knowledge_area_id' => ['nullable', 'integer', $this->existsInInstitution('knowledge_areas')],
            'description' => ['nullable', 'string', 'max:2000'],
            'default_weekly_hours' => [$req, 'numeric', 'min:0.5', 'max:40'],
            'default_credits' => ['nullable', 'integer', 'min:0', 'max:30'],
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => 'Use mayúsculas, números, guion o guion bajo (p. ej. MAT o ING-2).'];
    }

    public function attributes(): array
    {
        return ['code' => 'el código', 'name' => 'el nombre', 'default_weekly_hours' => 'la intensidad horaria', 'knowledge_area_id' => 'el área'];
    }

    protected function prepareForValidation(): void
    {
        $this->nullIfEmpty(['knowledge_area_id', 'description', 'default_credits']);
        if (is_string($this->code)) {
            $this->merge(['code' => mb_strtoupper(trim($this->code))]);
        }
    }
}
