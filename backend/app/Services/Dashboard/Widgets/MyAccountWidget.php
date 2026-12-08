<?php

namespace App\Services\Dashboard\Widgets;

use App\Models\LoginAttempt;
use App\Models\Role;
use App\Models\User;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\DashboardWidget;

class MyAccountWidget implements DashboardWidget
{
    public function key(): string
    {
        return 'my_account';
    }

    public function permission(): string
    {
        return 'dashboard.view';
    }

    public function resolve(User $user, DashboardFilters $filters): array
    {
        // El ingreso actual ya actualizó last_login_at; se muestra el anterior desde la bitácora de accesos.
        $previous = LoginAttempt::where('user_id', $user->id)->where('successful', true)
            ->latest('id')->skip(1)->first()?->created_at;

        return [
            'type' => 'list',
            'title' => 'Mi cuenta',
            'items' => [
                ['label' => 'Roles', 'value' => Role::whereIn('name', $user->getRoleNames())->pluck('display_name')->implode(', ') ?: 'Sin rol'],
                ['label' => 'Ingreso anterior', 'value' => $previous ? $previous->timezone(config('app.timezone'))->format('Y-m-d H:i') : 'Primer ingreso'],
                ['label' => 'Permisos efectivos', 'value' => (string) $user->getAllPermissions()->count()],
            ],
        ];
    }
}
