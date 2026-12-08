<?php

namespace App\Http\Requests\V1;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->isMethod('post')
            ? $this->user()->can('create', Role::class)
            : $this->user()->can('update', $this->route('role'));
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $role = $this->route('role');

        return [
            'display_name' => [$creating ? 'required' : 'sometimes', 'string', 'max:100',
                Rule::unique('roles', 'display_name')->ignore($role)],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'permissions' => [$creating ? 'present' : 'sometimes', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::exists('permissions', 'name')],
        ];
    }
}
