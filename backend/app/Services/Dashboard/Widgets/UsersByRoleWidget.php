<?php

namespace App\Services\Dashboard\Widgets;

use App\Models\Role;
use App\Models\User;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\DashboardWidget;
use Illuminate\Database\Eloquent\Builder;

class UsersByRoleWidget implements DashboardWidget
{
    use ScopesToInstitution;

    public function key(): string
    {
        return 'users_by_role';
    }

    public function permission(): string
    {
        return 'users.view';
    }

    public function resolve(User $user, DashboardFilters $filters): array
    {
        $roles = Role::query()
            ->withCount(['users' => fn (Builder $q) => $this->scopeInstitution($q, $user, 'users.institution_id')->where('users.is_active', true)])
            ->orderBy('id')
            ->get();

        return [
            'type' => 'distribution',
            'title' => 'Usuarios activos por rol',
            'data' => $roles->map(fn (Role $r) => ['label' => $r->display_name, 'value' => $r->users_count])->values()->all(),
        ];
    }
}
