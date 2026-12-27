<?php

namespace App\Services\Students;

use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\ClassSessionNote;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradingScale;
use App\Models\RiskFollowup;
use App\Models\Student;
use App\Models\StudentObservation;
use App\Models\StudentSubjectEnrollment;
use App\Models\User;
use App\Services\Evaluation\PeriodOverrides;
use App\Services\Grading\GradebookService;
use App\Services\Grading\GradeCalculator;
use Illuminate\Support\Facades\Gate;

/** Vistas de lectura de la ficha: notas por asignatura y línea de tiempo. */
class StudentRecordService
{
    private const FIELD_LABELS = [
        'document_type' => 'tipo de documento', 'document_number' => 'documento', 'first_name' => 'nombres', 'middle_name' => 'segundo nombre',
        'last_name' => 'primer apellido', 'second_last_name' => 'segundo apellido', 'birth_date' => 'fecha de nacimiento', 'sex' => 'sexo',
        'email' => 'correo', 'phone' => 'teléfono', 'mobile' => 'celular', 'address' => 'dirección', 'city' => 'ciudad',
        'emergency_contact_name' => 'contacto de emergencia', 'emergency_contact_phone' => 'teléfono de emergencia',
        'student_code' => 'código', 'admission_date' => 'fecha de ingreso', 'previous_school' => 'colegio anterior', 'profile' => 'salud y contexto',
    ];

    public function __construct(private readonly GradebookService $gradebook, private readonly PeriodOverrides $overrides) {}

    /**
     * Notas de la matrícula: por asignatura, la nota de cada corte y la definitiva (proyectada si falta).
     * Estudiantes y acudientes (sin grades.view y sin ser docentes) solo ven cortes cerrados, es decir, publicados.
     *
     * @return array<string, mixed>|null
     */
    public function grades(User $viewer, Enrollment $enrollment): ?array
    {
        $publishedOnly = ! $viewer->can('grades.view') && ! $viewer->can('grades.create');
        $scale = GradingScale::defaultFor($enrollment->institution_id);
        $calc = new GradeCalculator($scale);
        $periods = AssessmentPeriod::where('academic_period_id', $enrollment->academic_period_id)->orderBy('sequence')->get();
        $sses = StudentSubjectEnrollment::with(['offering.subject', 'offering.group:id,code', 'offering.leadAssignment.teacher.person'])
            ->where('enrollment_id', $enrollment->id)->whereIn('status', ['active', 'transferred'])->get()
            ->sortBy(fn ($s) => [$s->status === 'active' ? 0 : 1, $s->offering->subject->name])->values();
        if ($sses->isEmpty()) {
            return null;
        }
        $assessments = Assessment::whereIn('subject_offering_id', $sses->pluck('subject_offering_id'))->get()->groupBy('subject_offering_id');
        $grades = Grade::whereIn('student_subject_enrollment_id', $sses->pluck('id'))->get()->groupBy('student_subject_enrollment_id');
        $overrides = $this->overrides->forSses($sses->pluck('id'));

        return [
            'academic_period_id' => $enrollment->academic_period_id,
            'published_only' => $publishedOnly,
            'assessment_periods' => $periods->map(fn ($p) => $this->gradebook->periodInfo($p))->values(),
            'scale' => $this->gradebook->scaleInfo($scale),
            'subjects' => $sses->map(function (StudentSubjectEnrollment $sse) use ($periods, $assessments, $grades, $calc, $publishedOnly, $overrides) {
                $mine = ($grades[$sse->id] ?? collect())->pluck('score', 'assessment_id')->all();
                $byPeriod = ($assessments[$sse->subject_offering_id] ?? collect())->groupBy('assessment_period_id');
                $rows = $periods->map(function ($p) use ($byPeriod, $mine, $calc, $publishedOnly, $overrides, $sse) {
                    $hidden = $publishedOnly && ! $p->isClosed();
                    $weights = ($byPeriod[$p->id] ?? collect())->pluck('weight', 'id')->map(fn ($w) => (float) $w)->all();
                    $r = $hidden ? ['score' => null, 'complete' => false, 'override' => null] : PeriodOverrides::apply($calc->periodScore($weights, $mine), $overrides[$sse->id][$p->id] ?? null);

                    return ['assessment_period_id' => $p->id, 'weight' => (float) $p->weight, 'score' => $r['score'], 'complete' => $r['complete'], 'level' => $calc->level($r['score']), 'hidden' => $hidden, 'override' => $r['override']];
                })->values();
                $final = $calc->finalScore($rows->map(fn ($x) => ['weight' => $x['weight'], 'score' => $x['score'], 'complete' => $x['complete']])->all());
                $teacher = $sse->offering->leadAssignment?->teacher;

                return [
                    'sse_id' => $sse->id,
                    'offering_id' => $sse->subject_offering_id,
                    'status' => $sse->status,
                    'subject' => ['code' => $sse->offering->subject->code, 'name' => $sse->offering->subject->name],
                    'group' => $sse->offering->group?->code,
                    'teacher' => $teacher?->person->full_name,
                    'periods' => $rows,
                    'final' => [...$final, 'level' => $calc->level($final['score']), 'passes' => $calc->passes($final['score'])],
                ];
            })->values(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function timeline(User $viewer, Student $student): array
    {
        $items = [];
        $enrollmentIds = $student->enrollments()->pluck('id');
        $logs = AuditLog::with('user:id,name')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('auditable_type', $student->getMorphClass())->where('auditable_id', $student->id))
                ->orWhere(fn ($w) => $w->where('auditable_type', (new Enrollment)->getMorphClass())->whereIn('auditable_id', $enrollmentIds)))
            ->whereNotIn('event', ['student.observation_added', 'student.observation_updated', 'student.risk_followup'])
            ->latest('id')->limit(200)->get();
        foreach ($logs as $log) {
            $items[] = ['date' => $log->created_at->toIso8601String(), 'kind' => explode('.', $log->event)[0], 'event' => $log->event,
                'title' => $this->title($log), 'detail' => $this->detail($log), 'actor' => $log->user?->name];
        }
        if (Gate::forUser($viewer)->allows('viewObservations', $student)) {
            foreach ($student->observations()->with('author:id,name')->latest('observed_on')->limit(200)->get() as $o) {
                if (! Gate::forUser($viewer)->allows('seeObservation', $o)) {
                    continue;
                }
                $items[] = ['date' => $o->observed_on->toDateString().'T12:00:00', 'kind' => 'observation', 'event' => 'observation.'.$o->type,
                    'title' => 'Observación '.mb_strtolower(StudentObservation::TYPES[$o->type]), 'detail' => mb_strimwidth($o->description, 0, 180, '…'), 'actor' => $o->author?->name];
            }
        }
        if ($viewer->canAny(['attendance.view', 'attendance.view_own'])) {
            $records = AttendanceRecord::with('session.offering.subject:id,name', 'session.teacher.person')
                ->where('student_id', $student->id)->whereIn('status', ['absent', 'late', 'excused'])->latest('id')->limit(100)->get();
            foreach ($records as $r) {
                $items[] = ['date' => $r->session->session_date->toDateString().'T'.$r->session->start_time, 'kind' => 'attendance', 'event' => 'attendance.'.$r->status,
                    'title' => AttendanceRecord::STATUSES[$r->status].' en '.$r->session->offering->subject->name, 'detail' => $r->note, 'actor' => $r->session->teacher?->person?->full_name];
            }
            $notes = ClassSessionNote::with('session.offering.subject:id,name', 'author:id,name')->where('student_id', $student->id)->latest('id')->limit(100)->get();
            foreach ($notes as $n) {
                $items[] = ['date' => $n->session->session_date->toDateString().'T'.$n->session->start_time, 'kind' => 'class_note', 'event' => 'class_note.'.$n->type,
                    'title' => $n->label().' en '.$n->session->offering->subject->name, 'detail' => $n->description, 'actor' => $n->author?->name];
            }
        }
        if ($viewer->canAny(['analytics.view', 'analytics.alerts', 'analytics.view_own'])) {
            foreach (RiskFollowup::with('author:id,name')->where('student_id', $student->id)->latest('id')->limit(100)->get() as $f) {
                $items[] = ['date' => $f->created_at->toIso8601String(), 'kind' => 'followup', 'event' => 'followup.'.$f->action,
                    'title' => 'Seguimiento de alerta: '.mb_strtolower(RiskFollowup::ACTIONS[$f->action] ?? $f->action), 'detail' => mb_strimwidth((string) $f->notes, 0, 180, '…'), 'actor' => $f->author?->name];
            }
        }
        usort($items, fn ($a, $b) => strcmp($b['date'], $a['date']));

        return $items;
    }

    private function title(AuditLog $log): string
    {
        $n = $log->new_values ?? [];
        $o = $log->old_values ?? [];

        return match ($log->event) {
            'student.created' => 'Registro en la institución',
            'student.updated' => 'Actualización de datos',
            'student.status_changed' => 'Estado: '.mb_strtolower(Student::STATUSES[$n['status'] ?? ''] ?? ($n['status'] ?? '')),
            'student.guardian_linked' => 'Acudiente vinculado: '.($n['guardian'] ?? ''),
            'student.guardian_updated' => 'Acudiente actualizado: '.($n['guardian'] ?? ''),
            'student.guardian_unlinked' => 'Acudiente desvinculado: '.($o['guardian'] ?? ''),
            'enrollment.created', 'enrollment.reactivated' => 'Matrícula en el grupo '.($n['group'] ?? ''),
            'enrollment.transferred' => 'Traslado del grupo '.($o['group'] ?? '').' al '.($n['group'] ?? ''),
            'enrollment.withdrawn' => 'Retiro de la institución',
            default => $log->event,
        };
    }

    private function detail(AuditLog $log): ?string
    {
        $n = $log->new_values ?? [];

        return match ($log->event) {
            'student.updated' => 'Campos: '.implode(', ', array_map(fn ($f) => self::FIELD_LABELS[$f] ?? $f, $n['fields'] ?? [])),
            'enrollment.transferred', 'enrollment.withdrawn' => isset($n['reason']) ? 'Motivo: '.$n['reason'] : null,
            default => null,
        };
    }
}
