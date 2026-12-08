<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base para listados: paginación, búsqueda y ordenamiento uniformes.
 * Convención: ?page=&per_page=&search=&sort=campo|-campo&filter[x]=
 */
abstract class ListRequest extends FormRequest
{
    /** @return list<string> */
    abstract protected function sortable(): array;

    public function authorize(): bool
    {
        return true; // La autorización se resuelve en el controlador (Policy).
    }

    public function rules(): array
    {
        $sorts = collect($this->sortable())->flatMap(fn ($c) => [$c, "-{$c}"])->implode(',');

        return array_merge([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', "in:{$sorts}"],
            'filter' => ['nullable', 'array'],
        ], $this->filterRules());
    }

    /** @return array<string, mixed> */
    protected function filterRules(): array
    {
        return [];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 15);
    }

    /** @return array{0: string, 1: string} */
    public function sortSpec(string $default): array
    {
        $sort = $this->validated('sort') ?? $default;

        return str_starts_with($sort, '-') ? [substr($sort, 1), 'desc'] : [$sort, 'asc'];
    }

    public function filter(string $key): mixed
    {
        return $this->validated('filter.'.$key);
    }
}
