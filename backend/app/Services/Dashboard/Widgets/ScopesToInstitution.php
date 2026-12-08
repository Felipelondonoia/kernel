<?php

namespace App\Services\Dashboard\Widgets;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Restringe consultas a la institución del usuario (un superadmin sin institución ve todo). */
trait ScopesToInstitution
{
    protected function scopeInstitution(Builder $query, User $user, string $column = 'institution_id'): Builder
    {
        if ($user->institution_id === null && $user->hasRole(RoleName::SuperAdmin->value)) {
            return $query;
        }

        return $query->where($column, $user->institution_id);
    }
}
