<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\ListAuditLogsRequest;
use App\Http\Resources\V1\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    public function index(ListAuditLogsRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('audit.view');
        $actor = $request->user();
        [$sort, $dir] = $request->sortSpec('-created_at');

        $logs = AuditLog::query()
            ->with('user:id,name')
            ->when(! ($actor->institution_id === null && $actor->hasRole(RoleName::SuperAdmin->value)),
                fn ($q) => $q->where('institution_id', $actor->institution_id))
            ->when($request->filter('event'), fn ($q, $e) => $q->where('event', 'like', "{$e}%"))
            ->when($request->filter('user_id'), fn ($q, $id) => $q->where('user_id', $id))
            ->when($request->filter('auditable_type'), fn ($q, $t) => $q->where('auditable_type', $t))
            ->when($request->filter('auditable_id'), fn ($q, $id) => $q->where('auditable_id', $id))
            ->when($request->filter('from'), fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($request->filter('to'), fn ($q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->orderBy($sort, $dir)->orderBy('id', $dir)
            ->paginate($request->perPage())
            ->withQueryString();

        return AuditLogResource::collection($logs);
    }
}
