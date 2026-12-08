<?php

namespace App\Http\Requests\V1;

use App\Support\InstitutionContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/** Base para validar que los identificadores referenciados pertenecen a la institución del usuario. */
abstract class InstitutionScopedRequest extends FormRequest
{
    protected function institutionId(): int
    {
        return InstitutionContext::idFor($this->user());
    }

    protected function existsInInstitution(string $table, string $column = 'institution_id'): Exists
    {
        return Rule::exists($table, 'id')->where($column, $this->institutionId());
    }

    protected function nullIfEmpty(array $keys): void
    {
        $merge = [];
        foreach ($keys as $key) {
            if ($this->has($key) && $this->input($key) === '') {
                $merge[$key] = null;
            }
        }
        $this->merge($merge);
    }
}
