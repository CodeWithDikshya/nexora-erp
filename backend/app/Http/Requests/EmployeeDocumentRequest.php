<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EmployeeDocumentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,docx', 'max:5120'],
        ];
    }
}
