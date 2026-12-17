<?php

namespace App\Http\Requests\Admin\System;

use App\Rules\ValidIndianState;
use Illuminate\Foundation\Http\FormRequest;

class UpdateInvoiceSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage administration') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];
        foreach (['gst_number', 'pan_number', 'cin_number', 'invoice_prefix'] as $key) {
            if ($this->has($key)) {
                $updates[$key] = strtoupper(trim((string) $this->input($key)));
            }
        }
        if ($this->has('invoice_next_number') && trim((string) $this->input('invoice_next_number')) === '') {
            $updates['invoice_next_number'] = null;
        }
        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:255'],
            'company_phone' => ['nullable', 'string', 'max:50'],
            'company_email' => ['nullable', 'email', 'max:255'],
            'company_address' => ['nullable', 'string', 'max:500'],
            'website_url' => ['nullable', 'string', 'max:255'],
            'store_state' => ['required', 'string', 'max:100', new ValidIndianState()],
            'gst_number' => ['nullable', 'string', 'max:15'],
            'pan_number' => ['nullable', 'string', 'max:50'],
            'cin_number' => ['nullable', 'string', 'max:50'],
            'invoice_prefix' => ['nullable', 'string', 'max:11', 'regex:/^[A-Z0-9\/-]*$/'],
            'invoice_next_number' => ['nullable', 'integer', 'min:1', 'max:99999999'],
            'default_tax_rate_id' => ['nullable', 'integer', 'exists:tax_rates,id'],
        ];
    }
}
