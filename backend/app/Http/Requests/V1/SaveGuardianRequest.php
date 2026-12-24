<?php

namespace App\Http\Requests\V1;

use App\Enums\DocumentType;
use App\Models\Guardian;
use Illuminate\Validation\Rule;

class SaveGuardianRequest extends InstitutionScopedRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('student'));
    }

    public function rules(): array
    {
        $creating = $this->route('guardian') === null;

        return self::guardianRules('', $this->institutionId(), $creating);
    }

    /** @return array<string, mixed> */
    public static function guardianRules(string $prefix, int $institutionId, bool $creating = true): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return [
            "{$prefix}person" => [$creating ? 'required' : 'sometimes', 'array'],
            "{$prefix}person.document_type" => [$req, Rule::enum(DocumentType::class)->except([DocumentType::NIT, DocumentType::RC])],
            "{$prefix}person.document_number" => [$req, 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/'],
            "{$prefix}person.first_name" => [$req, 'string', 'max:80'],
            "{$prefix}person.middle_name" => ['nullable', 'string', 'max:80'],
            "{$prefix}person.last_name" => [$req, 'string', 'max:80'],
            "{$prefix}person.second_last_name" => ['nullable', 'string', 'max:80'],
            "{$prefix}person.email" => ['nullable', 'email', 'max:150'],
            "{$prefix}person.phone" => ['nullable', 'string', 'max:30'],
            "{$prefix}person.mobile" => [$creating ? 'required_without:'.$prefix.'person.phone' : 'nullable', 'nullable', 'string', 'max:30'],
            "{$prefix}person.address" => ['nullable', 'string', 'max:200'],
            "{$prefix}person.city" => ['nullable', 'string', 'max:100'],
            "{$prefix}occupation" => ['nullable', 'string', 'max:120'],
            "{$prefix}workplace" => ['nullable', 'string', 'max:150'],
            "{$prefix}relationship" => [$req, Rule::in(array_keys(Guardian::RELATIONSHIPS))],
            "{$prefix}is_primary" => ['sometimes', 'boolean'],
            "{$prefix}lives_with_student" => ['sometimes', 'boolean'],
            "{$prefix}can_pick_up" => ['sometimes', 'boolean'],
            "{$prefix}is_financial_responsible" => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public static function guardianAttributes(string $prefix): array
    {
        return [
            "{$prefix}person.document_type" => 'el tipo de documento del acudiente',
            "{$prefix}person.document_number" => 'el documento del acudiente',
            "{$prefix}person.first_name" => 'los nombres del acudiente',
            "{$prefix}person.last_name" => 'los apellidos del acudiente',
            "{$prefix}person.mobile" => 'el celular del acudiente',
            "{$prefix}person.phone" => 'el teléfono del acudiente',
            "{$prefix}person.email" => 'el correo del acudiente',
            "{$prefix}relationship" => 'el parentesco',
        ];
    }

    public function attributes(): array
    {
        return self::guardianAttributes('');
    }

    /** @param array<string, mixed> $person @return array<string, mixed> */
    public static function cleanPerson(array $person): array
    {
        foreach ($person as $k => $v) {
            $person[$k] = is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v;
        }
        if (isset($person['document_number'])) {
            $person['document_number'] = preg_replace('/[\s.]/', '', (string) $person['document_number']);
        }
        if (isset($person['email'])) {
            $person['email'] = mb_strtolower($person['email']);
        }

        return $person;
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('person'))) {
            $this->merge(['person' => self::cleanPerson($this->input('person'))]);
        }
    }
}
