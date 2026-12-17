<?php

namespace App\Rules;

use App\Services\Checkout\StateCityService;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/** Validates that a city / district belongs to the verified dropdown catalog for its paired state. */
class ValidCityForState implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(private readonly string $stateField = 'state') {}

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $stateValue = (string) ($this->data[$this->stateField] ?? '');
        if ($stateValue === '') {
            return;
        }

        $service = app(StateCityService::class);
        if (! $service->resolveStateInfo($stateValue)) {
            return;
        }

        if ($service->resolveCanonicalCity($stateValue, (string) $value) === null) {
            $fail('Please select a valid city / district from the dropdown list for the selected state.');
        }
    }
}
