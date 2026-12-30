<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['institution_id', 'campus_id', 'code', 'name', 'category', 'serial', 'description', 'status', 'status_note'])]
class LoanItem extends Model
{
    public const CATEGORIES = ['video_beam' => 'Video beam', 'laptop' => 'Portátil', 'tablet' => 'Tableta', 'speaker' => 'Parlante', 'camera' => 'Cámara', 'kit' => 'Carro o kit de equipos', 'other' => 'Otro'];

    public const STATUSES = ['available' => 'Disponible', 'maintenance' => 'En mantenimiento', 'retired' => 'Dado de baja'];

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function bookings(): BelongsToMany
    {
        return $this->belongsToMany(Booking::class, 'booking_items');
    }
}
