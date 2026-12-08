<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;

class DashboardSummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('dashboard.view');
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'campus_id' => ['nullable', 'integer', 'exists:campuses,id'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            $from = $this->date('from');
            $to = $this->date('to') ?? now();
            if ($from && $from->diffInDays($to) > 366) {
                $validator->errors()->add('from', 'El rango máximo es de un año.');
            }
        }];
    }
}
