<?php

namespace App\Http\Requests\Admin\System;

use App\Support\StorefrontSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSideSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage administration') ?? false;
    }

    public function rules(): array
    {
        $platforms = array_keys(StorefrontSettings::SOCIAL_PLATFORMS);

        return [
            'logo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
            'contact_number' => ['required', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:1000'],
            'social_platform' => ['nullable', 'array'],
            'social_platform.*' => ['nullable', 'string', Rule::in($platforms)],
            'social_url' => ['nullable', 'array'],
            'social_url.*' => ['nullable', 'url', 'regex:/^https?:\/\//i', 'max:500'],
        ];
    }
}
