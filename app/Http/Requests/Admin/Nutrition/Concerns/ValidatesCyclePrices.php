<?php

namespace App\Http\Requests\Admin\Nutrition\Concerns;

use App\Models\SubscriptionPlan;
use Illuminate\Validation\Validator;

/**
 * A longer billing term must cost less per month than a shorter one
 * (quarterly < 3 x monthly, annual < 12 x monthly and < 4 x quarterly).
 * Only prices that are filled in and above zero are compared, and only when a price changes, so an
 * already mispriced plan can still be renamed or switched off.
 */
trait ValidatesCyclePrices
{
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['monthly_price', 'quarterly_price', 'annual_price'])) {
                return;
            }

            if (! $this->cyclePricesChanged()) {
                return;
            }

            $monthly = $this->cyclePrice('monthly_price');
            $quarterly = $this->cyclePrice('quarterly_price');
            $annual = $this->cyclePrice('annual_price');

            if ($monthly && $quarterly && $quarterly >= $monthly * 3 - 0.005) {
                $validator->errors()->add('quarterly_price', sprintf(
                    'The quarterly price (₹%s) is ₹%s a month, which is not cheaper than the monthly price (₹%s). It must be below ₹%s.',
                    $this->money($quarterly), $this->money($quarterly / 3), $this->money($monthly), $this->money($monthly * 3)
                ));
            }

            if ($monthly && $annual && $annual >= $monthly * 12 - 0.005) {
                $validator->errors()->add('annual_price', sprintf(
                    'The annual price (₹%s) is ₹%s a month, which is not cheaper than the monthly price (₹%s). It must be below ₹%s.',
                    $this->money($annual), $this->money($annual / 12), $this->money($monthly), $this->money($monthly * 12)
                ));
            }

            if ($quarterly && $annual && $annual >= $quarterly * 4 - 0.005) {
                $validator->errors()->add('annual_price', sprintf(
                    'The annual price (₹%s) is ₹%s a month, which is not cheaper than the quarterly price (₹%s a month). It must be below ₹%s.',
                    $this->money($annual), $this->money($annual / 12), $this->money($quarterly / 3), $this->money($quarterly * 4)
                ));
            }
        });
    }

    private function cyclePricesChanged(): bool
    {
        $id = $this->route('diet_plan');
        $plan = $id ? SubscriptionPlan::find($id) : null;

        if (! $plan) {
            return true;
        }

        foreach (['monthly_price', 'quarterly_price', 'annual_price'] as $key) {
            if (abs((float) $plan->{$key} - (float) $this->input($key)) >= 0.005) {
                return true;
            }
        }

        return false;
    }

    private function cyclePrice(string $key): ?float
    {
        $value = $this->input($key);

        return is_numeric($value) && (float) $value > 0 ? (float) $value : null;
    }

    private function money(float $amount): string
    {
        return rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
    }
}
