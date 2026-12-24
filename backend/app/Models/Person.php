<?php

namespace App\Models;

use App\Enums\DocumentType;
use Database\Factories\PersonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Identidad única de una persona. Una misma persona puede ser estudiante, docente,
 * acudiente y tener una cuenta de usuario, sin duplicar sus datos personales.
 */
#[Fillable([
    'institution_id', 'document_type', 'document_number', 'first_name', 'middle_name', 'last_name',
    'second_last_name', 'birth_date', 'sex', 'email', 'phone', 'mobile', 'address', 'city',
    'photo_path', 'emergency_contact_name', 'emergency_contact_phone',
])]
class Person extends Model
{
    /** @use HasFactory<PersonFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'people';

    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'birth_date' => 'date',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class);
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    public function guardian(): HasOne
    {
        return $this->hasOne(Guardian::class);
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => trim(implode(' ', array_filter([
            $this->first_name, $this->middle_name, $this->last_name, $this->second_last_name,
        ]))));
    }

    /** Menor de edad según la legislación colombiana (datos sensibles reforzados, Ley 1581). */
    public function isMinor(): bool
    {
        return $this->birth_date !== null && $this->birth_date->age < 18;
    }
}
