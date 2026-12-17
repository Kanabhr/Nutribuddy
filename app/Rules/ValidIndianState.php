<?php

namespace App\Rules;

use App\Services\Checkout\StateCityService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Validates that a state input resolves cleanly to an official catalog state / UT. */
class ValidIndianState implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! app(StateCityService::class)->resolveStateInfo((string) $value)) {
            $fail('Please select a valid state from the dropdown list.');
        }
    }
}
