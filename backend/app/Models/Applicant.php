<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'institution_id', 'academic_period_id', 'academic_level_id', 'code', 'token_hash', 'status',
    'document_type', 'document_number', 'first_name', 'middle_name', 'last_name', 'second_last_name', 'birth_date', 'sex',
    'address', 'previous_school', 'health_insurer', 'has_disability', 'family_notes',
    'guardian_document_type', 'guardian_document_number', 'guardian_first_name', 'guardian_last_name', 'guardian_relationship',
    'guardian_email', 'guardian_mobile', 'consent_at', 'interview_at', 'interview_place', 'interview_notes', 'interviewer_id',
    'decision_note', 'decided_by', 'decided_at', 'student_id', 'enrollment_id', 'invitation_id',
    'interview_test', 'interview_concept', 'interview_recommendations', 'interview_done_by', 'interview_done_at',
    'coord_at', 'coord_place', 'coordinator_id', 'validation_result', 'validation_notes', 'commitments', 'commitments_accepted',
    'validated_by', 'validated_at',
])]
class Applicant extends Model
{
    /** Etapas del aspirante, en orden. */
    public const STATUSES = [
        'submitted' => 'Pre-inscrito',
        'in_process' => 'En proceso',
        'admitted' => 'Admitido',
        'waitlisted' => 'Lista de espera',
        'rejected' => 'No admitido',
        'enrolled' => 'Matriculado',
        'withdrawn' => 'Desistió',
    ];

    public const OPEN = ['submitted', 'in_process', 'waitlisted'];

    /** Concepto de la entrevista con psicología. */
    public const CONCEPTS = ['favorable' => 'Favorable', 'favorable_with_notes' => 'Favorable con recomendaciones', 'not_favorable' => 'No favorable'];

    /** Resultado de la validación de coordinación académica. */
    public const VALIDATIONS = ['approved' => 'Cumple', 'with_commitments' => 'Cumple con compromisos', 'not_approved' => 'No cumple'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date', 'has_disability' => 'boolean', 'consent_at' => 'datetime', 'interview_at' => 'datetime',
            'decided_at' => 'datetime', 'family_notes' => 'encrypted', 'interview_notes' => 'encrypted', 'decision_note' => 'encrypted',
            'interview_test' => 'encrypted:array', 'interview_recommendations' => 'encrypted', 'interview_done_at' => 'datetime',
            'coord_at' => 'datetime', 'validation_notes' => 'encrypted', 'commitments' => 'array', 'commitments_accepted' => 'boolean', 'validated_at' => 'datetime',
        ];
    }

    public function fullName(): string
    {
        return trim(implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name, $this->second_last_name])));
    }

    public function guardianName(): string
    {
        return trim($this->guardian_first_name.' '.$this->guardian_last_name);
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'academic_level_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class, 'academic_period_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ApplicantDocument::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ApplicantEvent::class);
    }

    public function interviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'interviewer_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ApplicantPayment::class);
    }

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(AdmissionInvitation::class, 'invitation_id');
    }

    public function coordinator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinator_id');
    }

    public function interviewDoneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'interview_done_by');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }
}
