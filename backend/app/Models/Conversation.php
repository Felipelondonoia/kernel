<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Conversación uno a uno entre un funcionario y un acudiente sobre un estudiante. */
#[Fillable(['institution_id', 'student_id', 'staff_user_id', 'family_user_id', 'last_message_at', 'staff_last_read_at', 'family_last_read_at'])]
class Conversation extends Model
{
    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'staff_last_read_at' => 'datetime', 'family_last_read_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_user_id');
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(User::class, 'family_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function isParticipant(User $user): bool
    {
        return $user->id === $this->staff_user_id || $user->id === $this->family_user_id;
    }

    public function sideOf(User $user): string
    {
        return $user->id === $this->staff_user_id ? 'staff' : 'family';
    }
}
