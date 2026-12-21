<?php

namespace App\Rules;

use App\Services\Security\RecaptchaService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class RecaptchaV3 implements ValidationRule
{
    public function __construct(
        private readonly string $action
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $service = app(RecaptchaService::class);
        if (! $service->isEnabled()) {
            return;
        }

        if (! is_string($value) || ! $service->verify($value, $this->action, request()->ip())) {
            $fail('Security verification failed. Please refresh and try again.');
        }
    }

    /**
     * Convenience helper for FormRequest rules() arrays.
     *
     * @return array<int, mixed>
     */
    public static function ruleFor(string $action): array
    {
        if (! app(RecaptchaService::class)->isEnabled()) {
            return ['nullable', 'string'];
        }

        return ['required', 'string', new self($action)];
    }
}
