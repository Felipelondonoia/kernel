<?php

namespace App\Http\Requests\V1;

use App\Models\User;

class ListUsersRequest extends ListRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', User::class);
    }

    protected function sortable(): array
    {
        return ['name', 'email', 'created_at', 'last_login_at'];
    }

    protected function filterRules(): array
    {
        return [
            'filter.role' => ['nullable', 'string', 'exists:roles,name'],
            'filter.is_active' => ['nullable', 'boolean'],
        ];
    }
}
