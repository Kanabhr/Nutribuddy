<?php

namespace App\Http\Requests\Admin\Ecommerce;

use App\Support\OrderFlow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage orders') ?? false;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(OrderFlow::RETURN_STATUSES)],
            'refund_amount' => ['required', 'numeric', 'min:0'],
            'refund_override_reason' => ['nullable', 'string', 'max:1000'],
            'refund_arn' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9\/-]{6,50}$/'],
            'restock_to_batch' => ['nullable', 'boolean'],
            'admin_note' => ['nullable', 'string'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('refund_arn'))) {
            $this->merge(['refund_arn' => preg_replace('/\s+/', '', $this->input('refund_arn')) ?: null]);
        }
    }

    public function messages(): array
    {
        return [
            'refund_arn.regex' => 'Enter a valid UTR / payment reference (6-50 letters, numbers, "-" or "/").',
        ];
    }
}
