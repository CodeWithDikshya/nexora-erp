<?php

namespace App\Http\Requests;

use App\Enums\RoleKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['distinct', Rule::enum(RoleKey::class)],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
