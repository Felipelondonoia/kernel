<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SaveRoleRequest;
use App\Http\Requests\V1\StatusRequest;
use App\Http\Resources\V1\RoleResource;
use App\Models\Role;
use App\Services\AccessControlService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class RoleController extends Controller
{
    public function __construct(private readonly AccessControlService $access) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Role::class);

        $roles = Role::query()
            ->withCount('users')
            ->with('permissions:id,name')
            ->when($request->boolean('only_active'), fn ($q) => $q->active())
            ->orderByDesc('is_system')->orderBy('display_name')
            ->get();

        return RoleResource::collection($roles);
    }

    public function show(Role $role): RoleResource
    {
        Gate::authorize('view', $role);

        return new RoleResource($role->loadCount('users')->load('permissions:id,name'));
    }

    public function store(SaveRoleRequest $request): RoleResource
    {
        Gate::authorize('create', Role::class);
        $data = $request->validated();

        $role = new Role([
            'name' => $this->uniqueSlug($data['display_name']),
            'guard_name' => 'web',
            'is_system' => false,
            'is_active' => true,
        ]);

        $role = $this->access->saveRole($request->user(), $role, [
            'display_name' => $data['display_name'],
            'description' => $data['description'] ?? null,
        ], $data['permissions']);

        return new RoleResource($role->loadCount('users'));
    }

    public function update(SaveRoleRequest $request, Role $role): RoleResource
    {
        Gate::authorize('update', $role);
        $data = $request->validated();

        $role = $this->access->saveRole(
            $request->user(),
            $role,
            array_intersect_key($data, array_flip(['display_name', 'description'])),
            $data['permissions'] ?? null,
        );

        return new RoleResource($role->loadCount('users'));
    }

    public function updateStatus(StatusRequest $request, Role $role): RoleResource
    {
        Gate::authorize('changeStatus', $role);

        return new RoleResource($this->access->setRoleActive($request->user(), $role, $request->boolean('is_active'))->loadCount('users'));
    }

    private function uniqueSlug(string $displayName): string
    {
        $base = Str::slug($displayName, '_') ?: 'rol';
        $slug = $base;
        $i = 2;
        while (Role::where('name', $slug)->exists()) {
            $slug = "{$base}_{$i}";
            $i++;
        }

        return $slug;
    }
}
