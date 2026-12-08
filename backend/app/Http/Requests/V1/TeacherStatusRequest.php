<?php

namespace App\Http\Requests\V1;

use App\Enums\TeacherStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TeacherStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('changeStatus', $this->route('teacher'));
    }

    public function rules(): array
    {
        return ['status' => ['required', Rule::enum(TeacherStatus::class)]];
    }
}
