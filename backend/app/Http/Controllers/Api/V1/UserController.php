<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\ListUsersRequest;
use App\Http\Requests\V1\StatusRequest;
use App\Http\Requests\V1\StoreUserRequest;
use App\Http\Requests\V1\SyncUserPermissionsRequest;
use App\Http\Requests\V1\SyncUserRolesRequest;
use App\Http\Requests\V1\UpdateUserRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use App\Services\AccessControlService;
use App\Services\AuditLogger;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    public function __construct(
        private readonly AccessControlService $access,
        private readonly AuditLogger $audit,
    ) {}

    public function index(ListUsersRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);
        $actor = $request->user();
        [$sort, $dir] = $request->sortSpec('name');

        $users = User::query()
            ->with('roles')
            ->when(! ($actor->institution_id === null && $actor->hasRole(RoleName::SuperAdmin->value)),
                fn ($q) => $q->where('institution_id', $actor->institution_id))
            ->when($request->validated('search'), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")))
            ->when($request->filter('role'), fn ($q, $role) => $q->role($role))
            ->when($request->filter('is_active') !== null, fn ($q) => $q->where('is_active', (bool) $request->filter('is_active')))
            ->orderBy($sort, $dir)
            ->paginate($request->perPage())
            ->withQueryString();

        return UserResource::collection($users);
    }

    public function store(StoreUserRequest $request): UserResource
    {
        Gate::authorize('create', User::class);
        $actor = $request->user();
        $data = $request->validated();

        if (! empty($data['roles'])) {
            // La asignación inicial de roles exige el mismo permiso que la asignación posterior.
            Gate::authorize('assignRoles', new User(['institution_id' => $actor->institution_id]));
        }

        $user = DB::transaction(function () use ($data, $actor) {
            $user = User::create([
                ...Arr::only($data, ['name', 'email', 'password', 'must_change_password']),
                'is_active' => $data['is_active'] ?? true,
                'institution_id' => $actor->institution_id,
            ]);
            $this->audit->log('user.created', $user, [], Arr::only($user->toArray(), ['name', 'email', 'is_active']));

            if (! empty($data['roles'])) {
                $this->access->syncUserRoles($actor, $user, $data['roles']);
            }

            return $user;
        });

        return new UserResource($user->load('roles'));
    }

    public function show(User $user): UserResource
    {
        Gate::authorize('view', $user);

        return new UserResource($user->load(['roles', 'permissions']));
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        Gate::authorize('update', $user);
        $this->access->assertCanManageUser($request->user(), $user);

        $data = array_filter($request->validated(), fn ($v, $k) => ! ($k === 'password' && empty($v)), ARRAY_FILTER_USE_BOTH);

        DB::transaction(function () use ($user, $data) {
            $old = Arr::only($user->getOriginal(), array_keys($data));
            $user->fill($data)->save();
            $changes = Arr::except($user->getChanges(), ['updated_at']);
            if ($changes !== []) {
                $this->audit->log('user.updated', $user, Arr::only($old, array_keys($changes)), $changes);
            }
            if (array_key_exists('password', $changes)) {
                $user->tokens()->delete(); // Cambiar la contraseña revoca los dispositivos.
            }
        });

        return new UserResource($user->load('roles'));
    }

    public function updateStatus(StatusRequest $request, User $user): UserResource
    {
        Gate::authorize('changeStatus', $user);

        return new UserResource($this->access->setUserActive($request->user(), $user, $request->boolean('is_active'))->load('roles'));
    }

    public function syncRoles(SyncUserRolesRequest $request, User $user): UserResource
    {
        Gate::authorize('assignRoles', $user);

        return new UserResource($this->access->syncUserRoles($request->user(), $user, $request->validated('roles')));
    }

    public function syncPermissions(SyncUserPermissionsRequest $request, User $user): UserResource
    {
        Gate::authorize('assignPermissions', $user);

        return new UserResource($this->access->syncUserDirectPermissions($request->user(), $user, $request->validated('permissions'))->load('roles'));
    }
}
