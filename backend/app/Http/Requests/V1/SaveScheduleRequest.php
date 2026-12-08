<?php

namespace App\Http\Requests\V1;

use App\Models\Schedule;

/** Crear, actualizar o verificar (sin guardar) un bloque de horario. */
class SaveScheduleRequest extends InstitutionScopedRequest
{
    public function authorize(): bool
    {
        $schedule = $this->route('schedule');
        if ($schedule instanceof Schedule) {
            return $this->user()->can('update', $schedule);
        }

        return $this->user()->canAny(['schedules.create', 'schedules.update']);
    }

    public function rules(): array
    {
        $updating = $this->route('schedule') instanceof Schedule;
        $req = $updating ? 'sometimes' : 'required';

        return [
            // Al verificar una clase existente basta con schedule_id.
            'subject_offering_id' => [$updating ? 'prohibited' : 'required_without:schedule_id', 'integer', $this->existsInInstitution('subject_offerings')],
            'schedule_id' => ['nullable', 'integer', $this->existsInInstitution('schedules')],
            'weekday' => [$req, 'integer', 'between:1,7'],
            'start_time' => [$req, 'date_format:H:i'],
            'end_time' => [$req, 'date_format:H:i', 'after:start_time'],
            'classroom_id' => ['nullable', 'integer', $this->existsInInstitution('classrooms')],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'override' => ['sometimes', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['weekday' => 'el día', 'start_time' => 'la hora de inicio', 'end_time' => 'la hora de finalización', 'classroom_id' => 'el aula', 'subject_offering_id' => 'la asignatura del grupo'];
    }

    public function messages(): array
    {
        return ['end_time.after' => 'La hora de finalización debe ser posterior a la de inicio.'];
    }

    protected function prepareForValidation(): void
    {
        $this->nullIfEmpty(['classroom_id', 'valid_from', 'valid_to', 'override_reason']);
        foreach (['start_time', 'end_time'] as $k) {
            if (is_string($this->input($k)) && preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $this->input($k))) {
                $this->merge([$k => substr(str_pad($this->input($k), 5, '0', STR_PAD_LEFT), 0, 5)]);
            }
        }
    }
}
