<?php

namespace App\Http\Requests\Frontend;

use App\Rules\RecaptchaV3;
use Illuminate\Foundation\Http\FormRequest;

class StorePodcastGuestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'guest_name' => ['required', 'string', 'max:100'],
            'expertise' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'max:20'],
            'topic' => ['required', 'string', 'max:1000'],
            'recaptcha_token' => RecaptchaV3::ruleFor('podcast_guest'),
        ];
    }
}
