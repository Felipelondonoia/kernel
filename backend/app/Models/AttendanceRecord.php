<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Asistencia de un estudiante en una sesión de clase. */
#[Fillable(['class_session_id', 'student_subject_enrollment_id', 'student_id', 'status', 'note', 'recorded_by'])]
class AttendanceRecord extends Model
{
    public const STATUSES = ['present' => 'Presente', 'absent' => 'Ausente', 'late' => 'Llegó tarde', 'excused' => 'Excusado'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
