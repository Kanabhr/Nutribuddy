<?php

namespace App\Http\Requests\Admin\System;

use Illuminate\Foundation\Http\FormRequest;

class UpdateGeneralSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage administration') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('website_url')) {
            return;
        }

        $websiteUrl = trim((string) $this->input('website_url'));
        if ($websiteUrl === '') {
            $this->merge(['website_url' => null]);

            return;
        }

        if (! preg_match('#^https?://#i', $websiteUrl)) {
            $websiteUrl = 'https://'.$websiteUrl;
        }

        $this->merge(['website_url' => $websiteUrl]);
    }

    public function rules(): array
    {
        return [
            'site_name' => ['required', 'string', 'max:255'],
            'website_url' => ['nullable', 'url', 'max:255'],
            'meta_description' => ['nullable', 'string'],
            'meta_keywords' => ['nullable', 'string'],
            'custom_head_css' => ['nullable', 'string', 'max:50000'],
            'custom_head_scripts' => ['nullable', 'string', 'max:50000'],
            'custom_body_scripts' => ['nullable', 'string', 'max:50000'],
        ];
    }
}
