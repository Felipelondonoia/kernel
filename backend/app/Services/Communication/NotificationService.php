<?php

namespace App\Services\Communication;

use App\Enums\RoleName;
use App\Models\AssessmentPeriod;
use App\Models\AttendanceRecord;
use App\Models\CoexistenceCitation;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\IssuedDocument;
use App\Models\Student;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Avisos dentro de la plataforma. Un aviso con la misma clave (dedupe_key) se actualiza en lugar de
 * repetirse: por ejemplo, todas las inasistencias de un día llegan en un solo aviso.
 */
class NotificationService
{
    /** Ejecuta un aviso sin interrumpir la operación principal si algo falla. */
    public function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  iterable<int>  $userIds
     */
    public function notify(int $institutionId, iterable $userIds, string $type, string $title, ?string $body, ?string $url, ?int $studentId = null, ?string $dedupeKey = null): void
    {
        $now = now();
        $rows = collect($userIds)->unique()->map(fn ($id) => [
            'institution_id' => $institutionId, 'user_id' => $id, 'type' => $type, 'student_id' => $studentId,
            'dedupe_key' => $dedupeKey, 'title' => mb_substr($title, 0, 200), 'body' => $body ? mb_substr($body, 0, 500) : null,
            'url' => $url, 'read_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ])->values();
        $this->write($rows);
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    private function write(Collection $rows): void
    {
        foreach ($rows->chunk(500) as $chunk) {
            UserNotification::upsert($chunk->all(), ['user_id', 'dedupe_key'], ['type', 'title', 'body', 'url', 'student_id', 'read_at', 'updated_at']);
        }
    }

    /**
     * Usuarios acudientes (con cuenta activa) de los estudiantes indicados.
     *
     * @param  list<int>  $studentIds
     * @return Collection<int, Collection<int, int>> student_id => user_ids
     */
    public function familyUsers(array $studentIds): Collection
    {
        if (! $studentIds) {
            return collect();
        }
        $links = Guardian::query()->join('student_guardian', 'student_guardian.guardian_id', '=', 'guardians.id')
            ->whereIn('student_guardian.student_id', $studentIds)->get(['guardians.person_id', 'student_guardian.student_id']);
        $users = User::active()->whereIn('person_id', $links->pluck('person_id')->unique())->role(RoleName::Guardian->value)->pluck('id', 'person_id');

        return $links->groupBy('student_id')->map(fn ($g) => $g->map(fn ($l) => $users[$l->person_id] ?? null)->filter()->unique()->values());
    }

    public function markRead(User $user, string $dedupeKey): void
    {
        UserNotification::where('user_id', $user->id)->where('dedupe_key', $dedupeKey)->whereNull('read_at')->update(['read_at' => now()]);
    }

    // ---------------------------------------------------------------- Avisos de otros módulos

    /** Recalcula el aviso de inasistencias de un estudiante en un día (se borra si ya no hay ausencias). */
    public function refreshAbsences(Student $student, string $date): void
    {
        $student->loadMissing('person');
        $absences = AttendanceRecord::query()->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->join('subject_offerings', 'subject_offerings.id', '=', 'class_sessions.subject_offering_id')
            ->join('subjects', 'subjects.id', '=', 'subject_offerings.subject_id')
            ->where('attendance_records.student_id', $student->id)->whereDate('class_sessions.session_date', $date)
            ->where('attendance_records.status', 'absent')->orderBy('class_sessions.start_time')->pluck('subjects.name');
        $users = $this->familyUsers([$student->id])->get($student->id, collect());
        $key = "absence:{$student->id}:{$date}";
        if ($absences->isEmpty()) {
            UserNotification::whereIn('user_id', $users)->where('dedupe_key', $key)->delete();

            return;
        }
        $day = CarbonImmutable::parse($date)->locale('es')->translatedFormat('l j \d\e F');
        $n = $absences->count();
        $title = "{$student->person->first_name} no asistió a ".($n === 1 ? 'una clase' : "{$n} clases")." el {$day}";
        $this->notify($student->institution_id, $users, 'absence', $title, $absences->unique()->implode(', ').'.', "/estudiantes/{$student->id}?tab=asistencia", $student->id, $key);
    }

    public function citationScheduled(CoexistenceCitation $citation): void
    {
        $citation->loadMissing(['student.person', 'guardian']);
        $student = $citation->student;
        $users = $this->familyUsers([$student->id])->get($student->id, collect());
        if ($citation->guardian) {
            // Si la citación es para un acudiente en particular, el aviso le llega solo a él (si tiene cuenta).
            $users = User::active()->where('person_id', $citation->guardian->person_id)->pluck('id');
        }
        $when = CarbonImmutable::parse($citation->scheduled_at)->locale('es')->translatedFormat('l j \d\e F, g:i a');
        $this->notify($student->institution_id, $users, 'citation', "Citación del colegio: {$when}",
            "Sobre {$student->person->first_name}. Lugar: {$citation->place}.", "/estudiantes/{$student->id}?tab=convivencia", $student->id, "citation:{$citation->id}");
    }

    public function gradesPublished(AssessmentPeriod $period): void
    {
        $enrollments = Enrollment::with('student.person:id,first_name')->where('academic_period_id', $period->academic_period_id)->where('status', 'enrolled')->get();
        $family = $this->familyUsers($enrollments->pluck('student_id')->all());
        $now = now();
        $rows = $enrollments->flatMap(fn ($e) => $family->get($e->student_id, collect())->map(fn ($uid) => [
            'institution_id' => $e->institution_id, 'user_id' => $uid, 'type' => 'grades_published', 'student_id' => $e->student_id,
            'dedupe_key' => "grades:{$period->id}:{$e->student_id}", 'title' => "Notas del {$period->name} publicadas: {$e->student->person->first_name}",
            'body' => 'El corte se cerró y ya puede consultar las valoraciones.', 'url' => "/estudiantes/{$e->student_id}?tab=notas",
            'read_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ]));
        DB::transaction(fn () => $this->write($rows->values()));
    }

    /** @param Collection<int, IssuedDocument> $docs */
    public function reportCardsIssued(Collection $docs): void
    {
        $docs->loadMissing(['student.person:id,first_name', 'assessmentPeriod:id,name']);
        $family = $this->familyUsers($docs->pluck('student_id')->unique()->values()->all());
        $now = now();
        $rows = $docs->flatMap(fn ($d) => $family->get($d->student_id, collect())->map(fn ($uid) => [
            'institution_id' => $d->institution_id, 'user_id' => $uid, 'type' => 'report_card', 'student_id' => $d->student_id,
            'dedupe_key' => "report_card:{$d->assessment_period_id}:{$d->student_id}",
            'title' => "Boletín del {$d->assessmentPeriod?->name} disponible: {$d->student->person->first_name}",
            'body' => "Documento {$d->number}. Puede descargarlo desde la ficha.", 'url' => "/estudiantes/{$d->student_id}?tab=documentos",
            'read_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ]));
        $this->write($rows->values());
    }
}
