<?php

namespace App\Http\Requests\V1;

use App\Models\Classroom;
use Illuminate\Validation\Rule;

class SaveClassroomRequest extends InstitutionScopedRequest
{
    public function authorize(): bool
    {
        $c = $this->route('classroom');

        return $c instanceof Classroom ? $this->user()->can('update', $c) : $this->user()->can('create', Classroom::class);
    }

    public function rules(): array
    {
        $c = $this->route('classroom');
        $req = $c instanceof Classroom ? 'sometimes' : 'required';
        $campus = $this->input('campus_id', $c?->campus_id);

        return [
            'campus_id' => [$req, 'integer', $this->existsInInstitution('campuses')],
            'code' => [$req, 'string', 'max:30', Rule::unique('classrooms', 'code')->where('campus_id', $campus)->ignore($c?->id)],
            'name' => [$req, 'string', 'max:100'],
            'classroom_type' => [$req, Rule::in(array_keys(Classroom::TYPES))],
            'capacity' => [$req, 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return ['campus_id' => 'la sede', 'code' => 'el código', 'name' => 'el nombre', 'classroom_type' => 'el tipo', 'capacity' => 'la capacidad'];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->code)) {
            $this->merge(['code' => mb_strtoupper(trim($this->code))]);
        }
    }
}
