<?php

namespace App\Http\Requests\Frontend;

use App\Rules\ValidCityForState;
use App\Rules\ValidIndianState;
use Illuminate\Foundation\Http\FormRequest;

class CheckoutStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'max:500'],
            'state' => ['required', 'string', 'max:100', new ValidIndianState()],
            'city' => ['required', 'string', 'max:100', new ValidCityForState('state')],
            'pincode' => ['required', 'digits:6'],
        ];
    }
}
