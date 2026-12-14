<?php

namespace App\Http\Requests\Frontend\Account;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $raw = trim((string) $this->input('phone'));
            $compact = preg_replace('/[\s\-]+/', '', $raw) ?? $raw;
            if (preg_match('/^(?:\+?91)?([0-9]{10})$/', $compact, $m)) {
                $this->merge(['phone' => PhoneNumber::toTenDigits($m[1])]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'first_name' => 'required|string|max:255', 'last_name' => 'nullable|string|max:255',
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->user()?->id)],
            'phone' => ['nullable', 'string', 'regex:/^[0-9]{10}$/'], 'dob' => 'nullable|date', 'gender' => 'nullable|string',
            'bio' => 'nullable|string|max:1000', 'avatar' => 'nullable|image|max:5120',
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Please enter a valid 10-digit mobile number (numbers only).',
        ];
    }
}
