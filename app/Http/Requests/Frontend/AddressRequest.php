<?php

namespace App\Http\Requests\Frontend;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

abstract class AddressRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('phone')) {
            $this->merge([
                'phone' => PhoneNumber::with91Prefix((string) $this->input('phone')),
            ]);
        }

        if ($this->has('postal_code')) {
            $this->merge([
                'postal_code' => trim((string) $this->input('postal_code')),
            ]);
        }
    }

    public function rules(): array
    {
        $phoneRules = ['required', 'string', 'regex:/^91[0-9]{10}$/'];

        return [
            'label' => ['nullable', 'string', 'max:50'], 'full_name' => ['required', 'string', 'max:255'],
            'phone' => $phoneRules, 'email' => ['nullable', 'email', 'max:255'],
            'address_line_1' => ['required', 'string', 'max:255'], 'address_line_2' => ['nullable', 'string', 'max:255'],
            'landmark' => ['nullable', 'string', 'max:255'], 'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'], 'postal_code' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
            'country' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Please enter a valid 10-digit mobile number (numbers only).',
            'postal_code.regex' => 'Please enter a valid 6-digit pincode (numbers only).',
        ];
    }
}
