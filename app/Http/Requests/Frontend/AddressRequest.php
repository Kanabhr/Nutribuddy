<?php

namespace App\Http\Requests\Frontend;

use App\Services\Checkout\StateCityService;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

abstract class AddressRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('phone')) {
            $this->merge([
                'phone' => PhoneNumber::with91Prefix((string) $this->input('phone')),
            ]);
        }

        if ($this->has('postal_code')) {
            $this->merge([
                'postal_code' => trim((string) $this->input('postal_code')),
            ]);
        }

        $location = app(StateCityService::class);
        if ($this->has('state')) {
            $rawState = trim((string) $this->input('state'));
            $stateInfo = $location->resolveStateInfo($rawState);
            $canonicalState = $stateInfo['name'] ?? $rawState;
            $merge = ['state' => $canonicalState];

            if ($this->has('city')) {
                $rawCity = trim((string) $this->input('city'));
                $cities = $stateInfo ? ($location->checkoutCitiesForState($stateInfo['code']) ?? []) : [];
                $matchedCity = collect($cities)->first(fn (string $c) => strcasecmp($c, $rawCity) === 0);
                $merge['city'] = $matchedCity ?? $rawCity;
            }

            $this->merge($merge);
        } elseif ($this->has('city')) {
            $this->merge([
                'city' => trim((string) $this->input('city')),
            ]);
        }
    }

    public function rules(StateCityService $stateCityService): array
    {
        $phoneRules = ['required', 'string', 'regex:/^91[0-9]{10}$/'];

        return [
            'label' => ['nullable', 'string', 'max:50'],
            'full_name' => ['required', 'string', 'max:255'],
            'phone' => $phoneRules,
            'email' => ['nullable', 'email', 'max:255'],
            'address_line_1' => ['required', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'city' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail) use ($stateCityService): void {
                    if (! $this->boolean('enforce_catalog_city')) {
                        return;
                    }
                    $stateInfo = $stateCityService->resolveStateInfo((string) $this->input('state'));
                    if (! $stateInfo) {
                        return;
                    }
                    $cities = $stateCityService->checkoutCitiesForState($stateInfo['code']) ?? [];
                    $cityNeedle = trim((string) $value);
                    $exists = collect($cities)->contains(fn (string $c) => strcasecmp($c, $cityNeedle) === 0);
                    if (! $exists) {
                        $fail('Please select a valid city / district from the list for the selected state.');
                    }
                },
            ],
            'state' => [
                'required',
                'string',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail) use ($stateCityService): void {
                    if (! $stateCityService->resolveStateInfo((string) $value)) {
                        $fail('Please select a valid state from the list.');
                    }
                },
            ],
            'postal_code' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
            'country' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Please enter a valid 10-digit mobile number (numbers only).',
            'postal_code.regex' => 'Please enter a valid 6-digit pincode (numbers only).',
        ];
    }
}
