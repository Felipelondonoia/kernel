<?php

namespace App\Http\Resources\V1;

use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Teacher */
class TeacherResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $person = $this->person;
        $canSeeContact = $request->user()?->can('teachers.view') || $request->user()?->person_id === $this->person_id;

        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'full_name' => $person->full_name,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'contract_type' => $this->contract_type->value,
            'contract_type_label' => $this->contract_type->label(),
            'specialty' => $this->specialty,
            'education_level' => $this->education_level,
            'hire_date' => $this->hire_date?->toDateString(),
            'max_weekly_hours' => $this->max_weekly_hours !== null ? (float) $this->max_weekly_hours : null,
            'main_campus' => $this->whenLoaded('mainCampus', fn () => $this->mainCampus ? ['id' => $this->mainCampus->id, 'name' => $this->mainCampus->name] : null),
            'person' => [
                'id' => $person->id,
                'document_type' => $person->document_type->value,
                'document_number' => $person->document_number,
                'first_name' => $person->first_name,
                'middle_name' => $person->middle_name,
                'last_name' => $person->last_name,
                'second_last_name' => $person->second_last_name,
                'birth_date' => $canSeeContact ? $person->birth_date?->toDateString() : null,
                'email' => $canSeeContact ? $person->email : null,
                'phone' => $canSeeContact ? $person->phone : null,
                'mobile' => $canSeeContact ? $person->mobile : null,
                'address' => $canSeeContact ? $person->address : null,
                'city' => $canSeeContact ? $person->city : null,
            ],
            'subjects' => $this->whenLoaded('subjects', fn () => $this->subjects->map(fn ($s) => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name])->values()),
            // Cuenta de acceso vinculada (el controlador la adjunta como relación `account`).
            'user' => $this->when($this->resource->relationLoaded('account'), function () {
                $account = $this->resource->getRelation('account');

                return $account ? ['id' => $account->id, 'email' => $account->email, 'is_active' => $account->is_active] : null;
            }),
            'period_hours' => $this->when(isset($this->resource->period_hours), fn () => (float) $this->resource->period_hours),
            'assignments' => $this->when(isset($this->resource->period_assignments), fn () => $this->resource->period_assignments),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
