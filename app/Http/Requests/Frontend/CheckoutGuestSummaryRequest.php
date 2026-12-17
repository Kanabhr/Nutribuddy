<?php

namespace App\Http\Requests\Frontend;

use App\Rules\ValidIndianState;
use Illuminate\Foundation\Http\FormRequest;

class CheckoutGuestSummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'shipping_state' => ['nullable', 'string', 'max:100', new ValidIndianState()],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
        ];
    }
}
