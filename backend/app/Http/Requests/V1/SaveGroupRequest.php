<?php

namespace App\Http\Requests\V1;

use App\Models\AcademicGroup;
use Illuminate\Validation\Rule;

class SaveGroupRequest extends InstitutionScopedRequest
{
    public function authorize(): bool
    {
        $group = $this->route('group');

        return $group instanceof AcademicGroup ? $this->user()->can('update', $group) : $this->user()->can('create', AcademicGroup::class);
    }

    public function rules(): array
    {
        $group = $this->route('group');
        $req = $group instanceof AcademicGroup ? 'sometimes' : 'required';
        $inst = $this->institutionId();
        $periodId = $this->input('academic_period_id', $group?->academic_period_id);
        $campusId = $this->input('campus_id', $group?->campus_id);

        return [
            'academic_period_id' => [$req, 'integer', $this->existsInInstitution('academic_periods')],
            'academic_level_id' => [$req, 'integer', Rule::exists('academic_levels', 'id')->where(
                fn ($q) => $q->whereIn('program_id', fn ($p) => $p->select('id')->from('programs')->where('institution_id', $inst))
            )],
            'campus_id' => [$req, 'integer', $this->existsInInstitution('campuses')],
            'shift_id' => [$req, 'integer', $this->existsInInstitution('shifts')],
            'code' => [$req, 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/',
                Rule::unique('academic_groups', 'code')->where('academic_period_id', $periodId)->where('campus_id', $campusId)
                    ->whereNull('deleted_at')->ignore($group?->id)],
            'name' => [$req, 'string', 'max:80'],
            'capacity' => [$req, 'integer', 'min:1', 'max:200'],
            'classroom_id' => ['nullable', 'integer', $this->existsInInstitution('classrooms')],
            'homeroom_teacher_id' => ['nullable', 'integer', Rule::exists('teachers', 'id')->where('institution_id', $inst)->where('status', 'active')],
            'subject_ids' => [$group instanceof AcademicGroup ? 'prohibited' : 'sometimes', 'array'],
            'subject_ids.*' => ['integer', 'distinct', $this->existsInInstitution('subjects')],
        ];
    }

    public function messages(): array
    {
        return [
            'code.unique' => 'Ya existe un grupo con ese código en la misma sede y periodo.',
            'homeroom_teacher_id.exists' => 'El director de grupo debe ser un docente activo de la institución.',
        ];
    }

    public function attributes(): array
    {
        return [
            'academic_period_id' => 'el periodo', 'academic_level_id' => 'el grado o nivel', 'campus_id' => 'la sede',
            'shift_id' => 'la jornada', 'code' => 'el código', 'name' => 'el nombre', 'capacity' => 'el cupo',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->nullIfEmpty(['homeroom_teacher_id', 'classroom_id']);
        if (is_string($this->code)) {
            $this->merge(['code' => mb_strtoupper(trim($this->code))]);
        }
    }
}
