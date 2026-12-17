<?php

namespace App\Http\Requests\Frontend;

use App\Rules\ValidCityForState;
use App\Rules\ValidIndianState;
use App\Services\Checkout\StateCityService;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class InitiateProductSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $shippingSameAsBilling = $this->boolean('shipping_same_as_billing', true);

        return [
            'plan_id' => ['required', 'integer', 'exists:product_subscription_plans,id'],
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_gstin' => ['nullable', 'string', 'size:15', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],

            // Billing address (primary when using UI; auto-mirrored for legacy callers passing shipping/address_id only)
            'billing_address_id' => ['nullable', 'integer', 'exists:customer_addresses,id'],
            'use_new_billing_address' => ['nullable', 'boolean'],
            'billing_name' => ['required_without:billing_address_id', 'nullable', 'string', 'max:120'],
            'billing_phone' => ['required_without:billing_address_id', 'nullable', 'string', 'regex:/^91[0-9]{10}$/'],
            'billing_address_line_1' => ['required_without:billing_address_id', 'nullable', 'string', 'max:255'],
            'billing_address_line_2' => ['nullable', 'string', 'max:255'],
            'billing_city' => ['required_without:billing_address_id', 'nullable', 'string', 'max:100', new ValidCityForState('billing_state')],
            'billing_state' => ['required_without:billing_address_id', 'nullable', 'string', 'max:100', new ValidIndianState()],
            'billing_postal_code' => ['required_without:billing_address_id', 'nullable', 'string', 'regex:/^[0-9]{6}$/'],

            // Shipping address (optional if same as billing)
            'shipping_same_as_billing' => ['nullable', 'boolean'],
            'address_id' => ['nullable', 'integer', 'exists:customer_addresses,id'],
            'use_new_address' => ['nullable', 'boolean'],
            'shipping_name' => [$shippingSameAsBilling ? 'nullable' : 'required_without:address_id', 'nullable', 'string', 'max:120'],
            'shipping_phone' => [$shippingSameAsBilling ? 'nullable' : 'required_without:address_id', 'nullable', 'string', 'regex:/^91[0-9]{10}$/'],
            'shipping_address_line_1' => [$shippingSameAsBilling ? 'nullable' : 'required_without:address_id', 'nullable', 'string', 'max:255'],
            'shipping_address_line_2' => ['nullable', 'string', 'max:255'],
            'shipping_city' => [$shippingSameAsBilling ? 'nullable' : 'required_without:address_id', 'nullable', 'string', 'max:100', new ValidCityForState('shipping_state')],
            'shipping_state' => [$shippingSameAsBilling ? 'nullable' : 'required_without:address_id', 'nullable', 'string', 'max:100', new ValidIndianState()],
            'shipping_postal_code' => [$shippingSameAsBilling ? 'nullable' : 'required_without:address_id', 'nullable', 'string', 'regex:/^[0-9]{6}$/'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->boolean('use_new_billing_address')) {
            $this->merge(['billing_address_id' => null]);
        }

        if ($this->boolean('use_new_address')) {
            $this->merge(['address_id' => null]);
        }

        $hasExplicitBillingInput = $this->filled('billing_address_id')
            || $this->boolean('use_new_billing_address')
            || $this->filled('billing_address_line_1')
            || $this->filled('billing_name');

        if (! $hasExplicitBillingInput && ($this->filled('address_id') || $this->filled('shipping_address_line_1'))) {
            $this->merge([
                'shipping_same_as_billing' => true,
                'billing_address_id' => $this->input('address_id'),
                'use_new_billing_address' => $this->boolean('use_new_address'),
                'billing_name' => $this->input('shipping_name'),
                'billing_phone' => PhoneNumber::with91Prefix($this->input('shipping_phone')),
                'billing_address_line_1' => $this->input('shipping_address_line_1'),
                'billing_address_line_2' => $this->input('shipping_address_line_2'),
                'billing_city' => $this->input('shipping_city'),
                'billing_state' => $this->input('shipping_state'),
                'billing_postal_code' => $this->input('shipping_postal_code'),
            ]);
        } elseif (! $this->has('shipping_same_as_billing')) {
            $this->merge(['shipping_same_as_billing' => true]);
        }

        if ($this->filled('billing_phone')) {
            $this->merge(['billing_phone' => PhoneNumber::with91Prefix((string) $this->input('billing_phone'))]);
        }
        if ($this->filled('shipping_phone')) {
            $this->merge(['shipping_phone' => PhoneNumber::with91Prefix((string) $this->input('shipping_phone'))]);
        }
        if ($this->has('customer_gstin')) {
            $gst = strtoupper(trim((string) $this->input('customer_gstin')));
            $this->merge(['customer_gstin' => $gst !== '' ? $gst : null]);
        }

        $location = app(StateCityService::class);
        foreach ([['billing_state', 'billing_city'], ['shipping_state', 'shipping_city']] as [$sField, $cField]) {
            if ($this->filled($sField)) {
                $stateInfo = $location->resolveStateInfo((string) $this->input($sField));
                if ($stateInfo) {
                    $updates[$sField] = $stateInfo['name'];
                    if ($this->filled($cField)) {
                        $updates[$cField] = $location->resolveCanonicalCity($stateInfo['name'], (string) $this->input($cField))
                            ?? trim((string) $this->input($cField));
                    }
                    $this->merge($updates ?? []);
                    $updates = [];
                }
            }
        }
    }

    public function messages(): array
    {
        return [
            'customer_gstin.size' => 'Please enter a valid 15-character GSTIN (e.g. 24AAAAA0000A1Z5).',
            'customer_gstin.regex' => 'Please enter a valid 15-character GSTIN (e.g. 24AAAAA0000A1Z5).',
            'billing_phone.regex' => 'Please enter a valid 10-digit billing mobile number (numbers only).',
            'shipping_phone.regex' => 'Please enter a valid 10-digit shipping mobile number (numbers only).',
            'billing_postal_code.regex' => 'Please enter a valid 6-digit billing pincode (numbers only).',
            'shipping_postal_code.regex' => 'Please enter a valid 6-digit shipping pincode (numbers only).',
        ];
    }
}
