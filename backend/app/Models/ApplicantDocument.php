<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['applicant_id', 'admission_requirement_id', 'file_path', 'file_name', 'mime', 'size', 'status', 'comment', 'reviewed_by', 'reviewed_at'])]
class ApplicantDocument extends Model
{
    public const STATUSES = ['pending' => 'Por revisar', 'approved' => 'Aprobado', 'rejected' => 'Rechazado'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(AdmissionRequirement::class, 'admission_requirement_id');
    }
}
