<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOfferingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('offering'));
    }

    public function rules(): array
    {
        return ['weekly_hours' => ['required', 'numeric', 'min:0.5', 'max:40']];
    }
}
