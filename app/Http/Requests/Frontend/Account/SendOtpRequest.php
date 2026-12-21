<?php

namespace App\Http\Requests\Frontend\Account;

use App\Rules\RecaptchaV3;
use Illuminate\Foundation\Http\FormRequest;

class SendOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'phone' => 'required|numeric|digits:10',
            'recaptcha_token' => RecaptchaV3::ruleFor('login_send_otp'),
        ];
    }
}
