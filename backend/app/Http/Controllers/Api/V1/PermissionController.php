<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class PermissionController extends Controller
{
    /** Catálogo agrupado por módulo para construir la matriz de permisos. */
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Role::class);

        $permissions = Permission::query()->orderBy('id')->get(['id', 'name', 'module', 'action', 'description'])->groupBy('module');

        $modules = collect(PermissionCatalog::MODULES)->map(fn ($def, $module) => [
            'module' => $module,
            'label' => $def['label'],
            'permissions' => ($permissions[$module] ?? collect())->map(fn ($p) => [
                'name' => $p->name,
                'action' => $p->action,
                'description' => $p->description,
            ])->values(),
        ])->values();

        return response()->json(['data' => $modules]);
    }
}
