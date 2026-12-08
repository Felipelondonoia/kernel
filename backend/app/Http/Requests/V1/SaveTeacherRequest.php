<?php

namespace App\Http\Requests\V1;

use App\Enums\ContractType;
use App\Enums\DocumentType;
use App\Models\Teacher;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SaveTeacherRequest extends InstitutionScopedRequest
{
    public const EDUCATION_LEVELS = ['normalista', 'tecnico', 'tecnologo', 'licenciatura', 'profesional', 'especializacion', 'maestria', 'doctorado'];

    public function authorize(): bool
    {
        $teacher = $this->route('teacher');

        return $teacher instanceof Teacher ? $this->user()->can('update', $teacher) : $this->user()->can('create', Teacher::class);
    }

    public function rules(): array
    {
        $teacher = $this->route('teacher');
        $creating = ! $teacher instanceof Teacher;
        $req = $creating ? 'required' : 'sometimes';
        $inst = $this->institutionId();

        return [
            'person' => [$req, 'array'],
            'person.document_type' => [$req, Rule::enum(DocumentType::class)],
            'person.document_number' => [$req, 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/',
                Rule::unique('people', 'document_number')
                    ->where('institution_id', $inst)
                    ->where('document_type', $this->input('person.document_type', $teacher?->person?->document_type?->value))
                    ->ignore($teacher?->person_id)],
            'person.first_name' => [$req, 'string', 'max:80'],
            'person.middle_name' => ['nullable', 'string', 'max:80'],
            'person.last_name' => [$req, 'string', 'max:80'],
            'person.second_last_name' => ['nullable', 'string', 'max:80'],
            'person.birth_date' => ['nullable', 'date', 'before:-17 years'],
            'person.email' => ['nullable', 'email', 'max:150'],
            'person.phone' => ['nullable', 'string', 'max:30'],
            'person.mobile' => ['nullable', 'string', 'max:30'],
            'person.address' => ['nullable', 'string', 'max:200'],
            'person.city' => ['nullable', 'string', 'max:100'],

            'employee_code' => [$req, 'string', 'max:30', Rule::unique('teachers', 'employee_code')->where('institution_id', $inst)->ignore($teacher?->id)],
            'hire_date' => ['nullable', 'date', 'before_or_equal:today'],
            'contract_type' => [$req, Rule::enum(ContractType::class)],
            'specialty' => ['nullable', 'string', 'max:150'],
            'education_level' => ['nullable', Rule::in(self::EDUCATION_LEVELS)],
            'max_weekly_hours' => ['nullable', 'numeric', 'min:1', 'max:60'],
            'main_campus_id' => ['nullable', 'integer', $this->existsInInstitution('campuses')],
            'subject_ids' => ['sometimes', 'array'],
            'subject_ids.*' => ['integer', 'distinct', $this->existsInInstitution('subjects')],

            // Solo al crear: cuenta de acceso opcional con rol Docente.
            'account' => $creating ? ['nullable', 'array'] : ['prohibited'],
            'account.email' => ['required_with:account', 'email', 'max:150', Rule::unique('users', 'email')],
            'account.password' => ['required_with:account', 'string', Password::defaults(), 'confirmed'],
        ];
    }

    public function attributes(): array
    {
        return [
            'person.document_number' => 'el número de documento',
            'person.first_name' => 'los nombres',
            'person.last_name' => 'el primer apellido',
            'person.birth_date' => 'la fecha de nacimiento',
            'employee_code' => 'el código de empleado',
            'contract_type' => 'el tipo de vinculación',
            'max_weekly_hours' => 'la carga máxima semanal',
            'account.email' => 'el correo de acceso',
            'account.password' => 'la contraseña',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->nullIfEmpty(['hire_date', 'specialty', 'education_level', 'max_weekly_hours', 'main_campus_id', 'account']);
        if (is_array($this->input('person'))) {
            $person = $this->input('person');
            foreach ($person as $k => $v) {
                $person[$k] = is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;
            }
            if (isset($person['document_number'])) {
                $person['document_number'] = preg_replace('/[\s.]/', '', (string) $person['document_number']);
            }
            $this->merge(['person' => $person]);
        }
        if (is_array($this->input('account')) && isset($this->input('account')['email'])) {
            $this->merge(['account' => [...$this->input('account'), 'email' => mb_strtolower(trim($this->input('account')['email']))]]);
        }
    }
}
