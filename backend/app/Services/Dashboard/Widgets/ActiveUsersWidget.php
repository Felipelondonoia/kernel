<?php

namespace App\Services\Dashboard\Widgets;

use App\Models\User;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\DashboardWidget;

class ActiveUsersWidget implements DashboardWidget
{
    use ScopesToInstitution;

    public function key(): string
    {
        return 'active_users';
    }

    public function permission(): string
    {
        return 'users.view';
    }

    public function resolve(User $user, DashboardFilters $filters): array
    {
        $base = $this->scopeInstitution(User::query(), $user);
        $active = (clone $base)->where('is_active', true)->count();
        $total = (clone $base)->count();

        return [
            'type' => 'kpi',
            'title' => 'Usuarios activos',
            'value' => $active,
            'description' => "{$total} cuentas registradas",
        ];
    }
}
