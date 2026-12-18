<?php

namespace App\Http\Requests\Admin\Content;

use App\Support\ExpertEndorsementConfig;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpertEndorsementSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can('manage content') ?? false;
    }

    public function rules(): array
    {
        return [
            'eyebrow' => ['nullable', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'stats' => ['nullable', 'array', 'max:4'],
            'stats.*.value' => ['nullable', 'string', 'max:40'],
            'stats.*.label' => ['nullable', 'string', 'max:80'],
            'stats.*.color' => ['nullable', 'string', Rule::in(array_keys(ExpertEndorsementConfig::STAT_COLOR_OPTIONS))],
        ];
    }
}
