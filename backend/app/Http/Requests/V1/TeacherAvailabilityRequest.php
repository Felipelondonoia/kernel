<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;

class TeacherAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('teacher'));
    }

    public function rules(): array
    {
        return [
            'blocks' => ['present', 'array', 'max:50'],
            'blocks.*.weekday' => ['required', 'integer', 'between:1,7'],
            'blocks.*.start_time' => ['required', 'date_format:H:i'],
            'blocks.*.end_time' => ['required', 'date_format:H:i'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            $blocks = collect($this->input('blocks', []));
            foreach ($blocks as $i => $b) {
                if (($b['end_time'] ?? '') <= ($b['start_time'] ?? '')) {
                    $validator->errors()->add("blocks.{$i}.end_time", 'La hora final debe ser posterior a la inicial.');
                }
            }
            foreach ($blocks->groupBy('weekday') as $day => $items) {
                $sorted = $items->sortBy('start_time')->values();
                for ($i = 1; $i < $sorted->count(); $i++) {
                    if ($sorted[$i]['start_time'] < $sorted[$i - 1]['end_time']) {
                        $validator->errors()->add('blocks', 'Hay franjas que se superponen el mismo día.');

                        return;
                    }
                }
            }
        }];
    }
}
