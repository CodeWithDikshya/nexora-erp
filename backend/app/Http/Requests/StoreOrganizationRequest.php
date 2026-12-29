<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class StoreOrganizationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'currency' => ['required', 'string', 'size:3', 'uppercase', 'alpha:ascii'],
            'timezone' => ['required', 'timezone:all'],
            'subscription_plan_id' => ['required', 'integer', 'exists:subscription_plans,id'],
            'admin_name' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'email', 'max:160', 'unique:users,email'],
            'admin_password' => ['required', Password::defaults()],
        ];
    }
}
