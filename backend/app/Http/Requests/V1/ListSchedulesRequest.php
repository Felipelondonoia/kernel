<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;

class ListSchedulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->canAny(['schedules.view', 'schedules.view_own']);
    }

    public function rules(): array
    {
        return [
            'view' => ['required', 'in:group,teacher,classroom'],
            'id' => ['required', 'integer'],
            'academic_period_id' => ['nullable', 'integer'],
        ];
    }
}
