<?php

namespace App\Http\Requests\V1;

class ListAuditLogsRequest extends ListRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('audit.view');
    }

    protected function sortable(): array
    {
        return ['created_at', 'event'];
    }

    protected function filterRules(): array
    {
        return [
            'filter.event' => ['nullable', 'string', 'max:80'],
            'filter.user_id' => ['nullable', 'integer'],
            'filter.auditable_type' => ['nullable', 'string', 'max:150'],
            'filter.auditable_id' => ['nullable', 'integer'],
            'filter.from' => ['nullable', 'date'],
            'filter.to' => ['nullable', 'date', 'after_or_equal:filter.from'],
        ];
    }
}
