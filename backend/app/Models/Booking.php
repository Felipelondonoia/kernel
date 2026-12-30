<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

#[Fillable(['institution_id', 'requested_by', 'created_by', 'classroom_id', 'subject_offering_id', 'date', 'start_time', 'end_time', 'purpose', 'status',
    'delivered_at', 'delivered_by', 'returned_at', 'returned_by', 'return_condition', 'return_notes', 'cancelled_at', 'cancelled_by', 'cancel_reason'])]
class Booking extends Model
{
    public const STATUSES = ['reserved' => 'Reservada', 'delivered' => 'Entregada', 'returned' => 'Devuelta', 'cancelled' => 'Cancelada'];

    /** Tipos de espacio que se reservan (las aulas de clase no). */
    public const ROOM_TYPES = ['computer_lab', 'lab', 'auditorium', 'sports', 'other'];

    public const TZ = 'America/Bogota';

    protected function casts(): array
    {
        return ['date' => 'date', 'delivered_at' => 'datetime', 'returned_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(LoanItem::class, 'booking_items');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(SubjectOffering::class, 'subject_offering_id');
    }

    /** Reservas vigentes (no canceladas ni devueltas) que se cruzan con la franja. */
    public function scopeOverlapping(Builder $q, string $date, string $start, string $end): Builder
    {
        return $q->whereIn('status', ['reserved', 'delivered'])->whereDate('date', $date)->where('start_time', '<', $end)->where('end_time', '>', $start);
    }

    public function startsAt(): Carbon
    {
        return Carbon::parse($this->date->toDateString().' '.$this->start_time, self::TZ);
    }

    public function endsAt(): Carbon
    {
        return Carbon::parse($this->date->toDateString().' '.$this->end_time, self::TZ);
    }

    /** Entregada y sin devolver después de la hora de fin. */
    public function isOverdue(): bool
    {
        return $this->status === 'delivered' && $this->endsAt()->isPast();
    }
}
