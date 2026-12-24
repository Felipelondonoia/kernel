<?php

namespace App\Http\Requests\V1;

use App\Enums\DocumentType;
use App\Models\Student;
use Illuminate\Validation\Rule;

class SaveStudentRequest extends InstitutionScopedRequest
{
    public function authorize(): bool
    {
        $student = $this->route('student');
        if (! $student instanceof Student) {
            return $this->user()->can('create', Student::class)
                && (! $this->filled('academic_group_id') || $this->user()->canAny(['enrollments.create', 'enrollments.update']))
                && (! $this->has('profile') || $this->user()->can('students.view_sensitive'));
        }

        return $this->user()->can('update', $student) && (! $this->has('profile') || $this->user()->can('updateSensitive', $student));
    }

    public function rules(): array
    {
        $student = $this->route('student');
        $creating = ! $student instanceof Student;
        $req = $creating ? 'required' : 'sometimes';
        $inst = $this->institutionId();

        return [
            'person' => [$req, 'array'],
            'person.document_type' => [$req, Rule::enum(DocumentType::class)->except([DocumentType::NIT])],
            'person.document_number' => [$req, 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/',
                Rule::unique('people', 'document_number')->where('institution_id', $inst)
                    ->where('document_type', $this->input('person.document_type', $student?->person?->document_type?->value))
                    ->ignore($student?->person_id)],
            'person.first_name' => [$req, 'string', 'max:80'],
            'person.middle_name' => ['nullable', 'string', 'max:80'],
            'person.last_name' => [$req, 'string', 'max:80'],
            'person.second_last_name' => ['nullable', 'string', 'max:80'],
            'person.birth_date' => ['nullable', 'date', 'before:today', 'after:-30 years'],
            'person.sex' => ['nullable', Rule::in(['F', 'M', 'X'])],
            'person.email' => ['nullable', 'email', 'max:150'],
            'person.phone' => ['nullable', 'string', 'max:30'],
            'person.mobile' => ['nullable', 'string', 'max:30'],
            'person.address' => ['nullable', 'string', 'max:200'],
            'person.city' => ['nullable', 'string', 'max:100'],
            'person.emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'person.emergency_contact_phone' => ['nullable', 'string', 'max:30'],

            'student_code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/',
                Rule::unique('students', 'student_code')->where('institution_id', $inst)->ignore($student?->id)],
            'admission_date' => ['nullable', 'date', 'before_or_equal:today'],
            'previous_school' => ['nullable', 'string', 'max:150'],

            'profile' => ['sometimes', 'nullable', 'array'],
            'profile.blood_type' => ['nullable', Rule::in(['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'])],
            'profile.health_insurer' => ['nullable', 'string', 'max:120'],
            'profile.medical_conditions' => ['nullable', 'string', 'max:2000'],
            'profile.allergies' => ['nullable', 'string', 'max:2000'],
            'profile.medications' => ['nullable', 'string', 'max:2000'],
            'profile.has_disability' => ['sometimes', 'boolean'],
            'profile.support_needs' => ['nullable', 'string', 'max:2000'],
            'profile.socioeconomic_stratum' => ['nullable', 'integer', 'between:1,6'],
            'profile.sisben_group' => ['nullable', 'string', 'regex:/^[A-D]([1-9]|1[0-9]|2[01])?$/'],
            'profile.ethnic_group' => ['nullable', Rule::in(['ninguno', 'indigena', 'afrocolombiano', 'raizal', 'palenquero', 'rrom'])],
            'profile.is_conflict_victim' => ['sometimes', 'boolean'],
            'profile.lives_with' => ['nullable', 'string', 'max:150'],

            // Solo al crear: grupo y acudientes iniciales.
            'academic_group_id' => $creating ? ['nullable', 'integer', $this->existsInInstitution('academic_groups')] : ['prohibited'],
            'guardians' => $creating ? ['nullable', 'array', 'max:4'] : ['prohibited'],
            ...collect(SaveGuardianRequest::guardianRules('guardians.*.', $inst))->all(),
        ];
    }

    public function attributes(): array
    {
        return [
            'person.document_number' => 'el número de documento',
            'person.document_type' => 'el tipo de documento',
            'person.first_name' => 'los nombres',
            'person.last_name' => 'el primer apellido',
            'person.birth_date' => 'la fecha de nacimiento',
            'student_code' => 'el código del estudiante',
            'admission_date' => 'la fecha de ingreso',
            'profile.sisben_group' => 'el grupo del Sisbén',
            'academic_group_id' => 'el grupo',
            ...SaveGuardianRequest::guardianAttributes('guardians.*.'),
        ];
    }

    public function messages(): array
    {
        return [
            'person.document_number.unique' => 'Ya existe una persona registrada con este documento.',
            'profile.sisben_group.regex' => 'Use el formato del Sisbén IV (p. ej. A1, B4, C12).',
            'person.birth_date.after' => 'Revise la fecha de nacimiento.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->nullIfEmpty(['student_code', 'admission_date', 'previous_school', 'academic_group_id']);
        if (is_array($this->input('person'))) {
            $this->merge(['person' => SaveGuardianRequest::cleanPerson($this->input('person'))]);
        }
        if (is_array($this->input('guardians'))) {
            $this->merge(['guardians' => array_map(fn ($g) => is_array($g) && is_array($g['person'] ?? null) ? [...$g, 'person' => SaveGuardianRequest::cleanPerson($g['person'])] : $g, $this->input('guardians'))]);
        }
        if (is_array($this->input('profile'))) {
            $this->merge(['profile' => array_map(fn ($v) => is_string($v) && trim($v) === '' ? null : (is_string($v) ? trim($v) : $v), $this->input('profile'))]);
        }
        if (is_string($this->input('student_code'))) {
            $this->merge(['student_code' => mb_strtoupper(trim($this->input('student_code')))]);
        }
    }
}
