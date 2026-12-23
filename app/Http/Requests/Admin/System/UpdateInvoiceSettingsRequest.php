<?php

namespace App\Http\Requests\Admin\System;

use App\Rules\ValidIndianState;
use App\Services\Ecommerce\InvoiceCompanyProfile;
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
            'store_state' => ['required', 'string', 'max:100', new ValidIndianState()],
            'gst_number' => ['nullable', 'string', 'regex:'.InvoiceCompanyProfile::GSTIN_PATTERN],
            'pan_number' => ['nullable', 'string', 'regex:'.InvoiceCompanyProfile::PAN_PATTERN, function (string $attribute, mixed $value, \Closure $fail): void {
                $expected = InvoiceCompanyProfile::panFromGstin($this->input('gst_number'));
                if ($expected !== null && $value !== $expected) {
                    $fail("The PAN does not match the GSTIN, which contains {$expected}.");
                }
            }],
            'cin_number' => ['nullable', 'string', 'max:50'],
            'invoice_prefix' => ['nullable', 'string', 'max:11', 'regex:/^[A-Z0-9\/-]*$/'],
            'invoice_next_number' => ['nullable', 'integer', 'min:1', 'max:99999999'],
            'default_tax_rate_id' => ['nullable', 'integer', 'exists:tax_rates,id'],
            'diet_plan_gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return [
            'gst_number.regex' => 'Enter a valid 15-character GSTIN, e.g. 24AAAAA0000A1Z5.',
            'pan_number.regex' => 'Enter a valid 10-character PAN, e.g. AAAAA0000A.',
        ];
    }
}
