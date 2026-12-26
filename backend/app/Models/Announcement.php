<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Circular publicada a un público (acudientes, estudiantes, docentes, directivos), con lectura medida. */
#[Fillable(['institution_id', 'title', 'body', 'audience', 'requires_ack', 'status', 'recipients_count', 'published_at', 'created_by',
    'withdrawn_at', 'withdrawn_by', 'withdraw_reason'])]
class Announcement extends Model
{
    protected function casts(): array
    {
        return ['audience' => 'array', 'requires_ack' => 'boolean', 'published_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(AnnouncementRecipient::class);
    }

    public function isWithdrawn(): bool
    {
        return $this->status === 'withdrawn';
    }
}
