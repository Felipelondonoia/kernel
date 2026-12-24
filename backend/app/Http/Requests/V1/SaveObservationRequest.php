<?php

namespace App\Http\Requests\V1;

use App\Models\StudentObservation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveObservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $obs = $this->route('observation');

        return $obs instanceof StudentObservation
            ? $this->user()->can('updateObservation', $obs) && $obs->student_id === $this->route('student')->id
            : $this->user()->can('createObservation', $this->route('student'));
    }

    public function rules(): array
    {
        $req = $this->route('observation') ? 'sometimes' : 'required';

        return [
            'type' => [$req, Rule::in(array_keys(StudentObservation::TYPES))],
            'observed_on' => [$req, 'date', 'before_or_equal:today', 'after:-1 year'],
            'description' => [$req, 'string', 'min:10', 'max:4000'],
            'actions_taken' => ['nullable', 'string', 'max:4000'],
            'is_confidential' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['type' => 'el tipo', 'observed_on' => 'la fecha', 'description' => 'la descripción', 'actions_taken' => 'las acciones'];
    }
}
