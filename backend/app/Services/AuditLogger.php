<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Registro centralizado de operaciones críticas.
 * Nunca almacena secretos: los campos sensibles se eliminan antes de persistir.
 */
class AuditLogger
{
    private const SENSITIVE = ['password', 'password_confirmation', 'remember_token', 'token', 'current_password'];

    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    public function log(string $event, ?Model $auditable = null, array $old = [], array $new = [], ?User $actor = null): AuditLog
    {
        $actor ??= $this->request->user();

        return AuditLog::create([
            'institution_id' => $actor?->institution_id ?? ($auditable?->getAttribute('institution_id')),
            'user_id' => $actor?->getKey(),
            'event' => $event,
            'auditable_type' => $auditable ? $auditable->getMorphClass() : null,
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $old === [] ? null : Arr::except($old, self::SENSITIVE),
            'new_values' => $new === [] ? null : Arr::except($new, self::SENSITIVE),
            'ip_address' => $this->request->ip(),
            'user_agent' => Str::limit((string) $this->request->userAgent(), 250, ''),
        ]);
    }
}
