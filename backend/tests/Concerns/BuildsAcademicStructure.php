<?php

namespace Tests\Concerns;

use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\AssessmentPeriod;
use App\Models\Campus;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\Person;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\TeachingAssignment;
use Database\Seeders\AcademicStructureSeeder;
use Database\Seeders\GradingSeeder;
use Database\Seeders\InstitutionSeeder;

/** Estructura académica real (seeders) de la institución DEMO para pruebas de dominio. */
trait BuildsAcademicStructure
{
    protected AcademicPeriod $period;

    protected function seedAcademicStructure(): void
    {
        $this->seed([InstitutionSeeder::class, AcademicStructureSeeder::class, GradingSeeder::class]);
        $this->institution = Institution::where('code', 'DEMO')->firstOrFail();
        $this->period = AcademicPeriod::where('institution_id', $this->institution->id)->where('status', 'in_progress')->firstOrFail();
    }

    protected function subject(string $code): Subject
    {
        return Subject::where('institution_id', $this->institution->id)->where('code', $code)->firstOrFail();
    }

    /** @param list<string> $subjectCodes */
    protected function makeTeacher(array $subjectCodes = [], array $attributes = []): Teacher
    {
        $teacher = Teacher::factory()->create(['institution_id' => $this->institution->id, ...$attributes]);
        $teacher->subjects()->sync(collect($subjectCodes)->map(fn ($c) => $this->subject($c)->id)->all());

        return $teacher;
    }

    protected function makeGroup(string $code = '601', ?AcademicPeriod $period = null): AcademicGroup
    {
        $inst = $this->institution->id;

        return AcademicGroup::create([
            'institution_id' => $inst,
            'academic_period_id' => ($period ?? $this->period)->id,
            'academic_level_id' => AcademicLevel::whereHas('program', fn ($q) => $q->where('institution_id', $inst))->where('sequence', 6)->value('id'),
            'campus_id' => Campus::where('institution_id', $inst)->where('code', 'PRINCIPAL')->value('id'),
            'shift_id' => Shift::where('institution_id', $inst)->where('code', 'MAN')->value('id'),
            'code' => $code,
            'name' => "Grupo {$code}",
            'capacity' => 35,
            'is_active' => true,
        ]);
    }

    protected function makeOffering(AcademicGroup $group, string $subjectCode, float $hours = 4): SubjectOffering
    {
        return SubjectOffering::create([
            'institution_id' => $group->institution_id,
            'academic_period_id' => $group->academic_period_id,
            'academic_group_id' => $group->id,
            'subject_id' => $this->subject($subjectCode)->id,
            'weekly_hours' => $hours,
            'status' => 'active',
        ]);
    }

    protected function assignDirectly(SubjectOffering $offering, Teacher $teacher): TeachingAssignment
    {
        return TeachingAssignment::create([
            'subject_offering_id' => $offering->id, 'teacher_id' => $teacher->id, 'role' => 'lead',
            'starts_on' => now()->toDateString(), 'assigned_hours' => $offering->weekly_hours, 'status' => 'active',
        ]);
    }

    protected function makeClassroom(string $code = 'A1', int $capacity = 40, string $campus = 'PRINCIPAL'): Classroom
    {
        return Classroom::create([
            'institution_id' => $this->institution->id,
            'campus_id' => Campus::where('institution_id', $this->institution->id)->where('code', $campus)->value('id'),
            'code' => $code, 'name' => "Aula {$code}", 'classroom_type' => 'classroom', 'capacity' => $capacity, 'is_active' => true,
        ]);
    }

    protected function scheduleDirectly(SubjectOffering $offering, int $weekday, string $start, string $end, ?Classroom $room = null): Schedule
    {
        return Schedule::create([
            'institution_id' => $offering->institution_id, 'subject_offering_id' => $offering->id, 'classroom_id' => $room?->id,
            'weekday' => $weekday, 'start_time' => $start, 'end_time' => $end,
            'valid_from' => $this->period->starts_on->toDateString(), 'valid_to' => $this->period->ends_on->toDateString(), 'status' => 'active',
        ]);
    }

    /**
     * Matricula estudiantes ficticios en el grupo y los inscribe en sus asignaturas activas.
     *
     * @return list<StudentSubjectEnrollment> inscripciones en la asignatura indicada
     */
    protected function enrollStudents(AcademicGroup $group, int $count, SubjectOffering $offering): array
    {
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $person = Person::factory()->create(['institution_id' => $group->institution_id, 'document_type' => 'TI']);
            $student = Student::create(['institution_id' => $group->institution_id, 'person_id' => $person->id, 'student_code' => 'E'.$person->id, 'status' => 'active']);
            $enrollment = Enrollment::create(['institution_id' => $group->institution_id, 'student_id' => $student->id, 'academic_period_id' => $group->academic_period_id, 'academic_group_id' => $group->id, 'status' => 'enrolled', 'enrolled_at' => now()->toDateString()]);
            foreach (SubjectOffering::where('academic_group_id', $group->id)->where('status', 'active')->get() as $o) {
                $sse = StudentSubjectEnrollment::create(['enrollment_id' => $enrollment->id, 'subject_offering_id' => $o->id, 'status' => 'active']);
                if ($o->id === $offering->id) {
                    $out[] = $sse;
                }
            }
        }

        return $out;
    }

    protected function corte(int $sequence): AssessmentPeriod
    {
        return AssessmentPeriod::where('academic_period_id', $this->period->id)->where('sequence', $sequence)->firstOrFail();
    }
}
