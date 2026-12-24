<?php

namespace App\Http\Resources\V1;

use App\Models\Guardian;
use App\Models\Student;
use App\Models\StudentProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Estudiante. Los datos de contacto y dirección solo se envían a quien puede verlos
 * (viewContact) y el perfil de salud y contexto solo con students.view_sensitive.
 *
 * @mixin Student
 */
class StudentResource extends JsonResource
{
    public bool $detailed = false;

    public function detailed(): static
    {
        $this->detailed = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $user = $request->user();
        $person = $this->person;
        $contact = $this->detailed && $user->can('viewContact', $this->resource);
        $enrollment = $this->resource->getAttribute('current_enrollment');

        return [
            'id' => $this->id,
            'student_code' => $this->student_code,
            'full_name' => $person->full_name,
            'sort_name' => trim($person->last_name.' '.$person->second_last_name).', '.trim($person->first_name.' '.$person->middle_name),
            'status' => $this->status,
            'status_label' => Student::STATUSES[$this->status] ?? $this->status,
            'age' => $person->birth_date?->age,
            'admission_date' => $this->admission_date?->toDateString(),
            'previous_school' => $this->when($this->detailed, $this->previous_school),
            'enrollment' => $enrollment ? [
                'id' => $enrollment->id,
                'status' => $enrollment->status,
                'academic_period_id' => $enrollment->academic_period_id,
                'group' => $enrollment->group ? ['id' => $enrollment->group->id, 'code' => $enrollment->group->code, 'name' => $enrollment->group->name, 'level' => $enrollment->group->level?->name] : null,
                'enrolled_at' => $enrollment->enrolled_at?->toDateString(),
                'withdrawn_at' => $enrollment->withdrawn_at?->toDateString(),
                'withdrawal_reason' => $enrollment->withdrawal_reason,
            ] : null,
            'person' => [
                'id' => $person->id,
                'document_type' => $person->document_type->value,
                'document_number' => $person->document_number,
                'first_name' => $person->first_name,
                'middle_name' => $person->middle_name,
                'last_name' => $person->last_name,
                'second_last_name' => $person->second_last_name,
                'birth_date' => $person->birth_date?->toDateString(),
                'sex' => $person->sex,
                'email' => $contact ? $person->email : null,
                'phone' => $contact ? $person->phone : null,
                'mobile' => $contact ? $person->mobile : null,
                'address' => $contact ? $person->address : null,
                'city' => $contact ? $person->city : null,
                'emergency_contact_name' => $contact ? $person->emergency_contact_name : null,
                'emergency_contact_phone' => $contact ? $person->emergency_contact_phone : null,
            ],
            'guardians' => $this->when($this->detailed && $this->resource->relationLoaded('guardians'), fn () => $this->guardians
                ->sortByDesc(fn ($g) => $g->pivot->is_primary)->values()
                ->map(fn (Guardian $g) => [
                    'id' => $g->id,
                    'full_name' => $g->person->full_name,
                    'relationship' => $g->pivot->relationship,
                    'relationship_label' => Guardian::RELATIONSHIPS[$g->pivot->relationship] ?? $g->pivot->relationship,
                    'is_primary' => (bool) $g->pivot->is_primary,
                    'lives_with_student' => (bool) $g->pivot->lives_with_student,
                    'can_pick_up' => (bool) $g->pivot->can_pick_up,
                    'is_financial_responsible' => (bool) $g->pivot->is_financial_responsible,
                    'occupation' => $contact ? $g->occupation : null,
                    'workplace' => $contact ? $g->workplace : null,
                    // Docentes ven el celular y correo para contactar a la familia; dirección y documento, solo personal autorizado.
                    'person' => [
                        'document_type' => $contact ? $g->person->document_type->value : null,
                        'document_number' => $contact ? $g->person->document_number : null,
                        'first_name' => $g->person->first_name,
                        'middle_name' => $g->person->middle_name,
                        'last_name' => $g->person->last_name,
                        'second_last_name' => $g->person->second_last_name,
                        'mobile' => $g->person->mobile,
                        'phone' => $g->person->phone,
                        'email' => $g->person->email,
                        'address' => $contact ? $g->person->address : null,
                        'city' => $contact ? $g->person->city : null,
                    ],
                    'siblings' => $contact ? $g->students->where('id', '!=', $this->id)->map(fn ($s) => ['id' => $s->id, 'full_name' => $s->person->full_name])->values() : [],
                ])),
            'profile' => $this->when($this->detailed && $user->can('viewSensitive', $this->resource), function () {
                $p = $this->profile;

                return $p ? collect(StudentProfile::FIELDS)->mapWithKeys(fn ($f) => [$f => $p->{$f}])->all() : null;
            }),
            'permissions' => $this->when($this->detailed, fn () => [
                'update' => $user->can('update', $this->resource),
                'change_status' => $user->can('changeStatus', $this->resource),
                'enroll' => $user->can('enroll', $this->resource),
                'view_sensitive' => $user->can('viewSensitive', $this->resource),
                'update_sensitive' => $user->can('updateSensitive', $this->resource),
                'view_contact' => $contact,
                'view_observations' => $user->can('viewObservations', $this->resource),
                'create_observation' => $user->can('createObservation', $this->resource),
            ]),
        ];
    }
}
