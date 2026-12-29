<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Enlace personal que secretaría envía por correo para que la familia inscriba al aspirante. */
#[Fillable([
    'institution_id', 'academic_period_id', 'academic_level_id', 'guardian_name', 'email', 'token_hash', 'mail_status',
    'sent_count', 'last_sent_at', 'expires_at', 'used_at', 'created_by',
])]
class AdmissionInvitation extends Model
{
    public const DAYS = 30;

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_sent_at' => 'datetime', 'expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    /** sent | used | expired | failed */
    public function state(): string
    {
        return match (true) {
            $this->used_at !== null => 'used',
            $this->expires_at->isPast() => 'expired',
            $this->mail_status === 'failed' => 'failed',
            default => 'sent',
        };
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'academic_level_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function applicant(): HasOne
    {
        return $this->hasOne(Applicant::class, 'invitation_id');
    }
}
