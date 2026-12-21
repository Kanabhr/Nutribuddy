<?php

namespace App\Http\Requests\Frontend;

use App\Rules\RecaptchaV3;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreNewsletterSubscriberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
            'source' => ['nullable', 'string', Rule::in(['footer', 'newsletter_block', 'website'])],
            'recaptcha_token' => RecaptchaV3::ruleFor('newsletter_subscribe'),
        ];
    }
}
