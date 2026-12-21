<?php

namespace App\Http\Requests\Admin\Access;

use App\Rules\RecaptchaV3;
use Illuminate\Foundation\Http\FormRequest;

class AdminLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required'],
            'recaptcha_token' => RecaptchaV3::ruleFor('admin_login'),
        ];
    }
}
