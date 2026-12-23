<?php

namespace App\Services\Nutrition;

use App\Models\CustomerAddress;
use App\Models\DietSubscription;
use App\Models\Setting;
use App\Services\PricingService;
use Illuminate\Support\Facades\Schema;

/**
 * GST on diet plans. Plan prices include GST, as product prices without their own rate do: the customer
 * pays the listed price and the invoice shows how much of it is tax. No rate set means no GST lines.
 */
class DietGstService
{
    public const SETTING_KEY = 'diet_plan_gst_rate';

    public static function currentRate(): ?float
    {
        $rate = Setting::get(self::SETTING_KEY);

        return is_numeric($rate) && (float) $rate > 0 ? round((float) $rate, 2) : null;
    }

    /** Record the rate and customer state on a new paid subscription. */
    public static function stamp(DietSubscription $subscription): void
    {
        $rate = self::currentRate();

        if ($rate === null || (float) $subscription->amount_paid <= 0 || $subscription->gst_rate !== null) {
            return;
        }

        // Purchases must keep working if the code is deployed before the migration has run.
        if (! Schema::hasColumn($subscription->getTable(), 'gst_rate')) {
            return;
        }

        $subscription->gst_rate = $rate;
        $subscription->gst_state = CustomerAddress::where('user_id', $subscription->user_id)
            ->orderByDesc('is_default_billing')
            ->orderByDesc('is_default_shipping')
            ->latest('id')
            ->value('state');
    }

    /**
     * @return array{rate: float, taxable: float, tax: float, state: string, lines: array<string, float>}|null
     */
    public static function breakdown(DietSubscription $subscription, string $sellerState): ?array
    {
        $rate = (float) $subscription->gst_rate;
        $total = round((float) $subscription->amount_paid, 2);

        if ($rate <= 0 || $total <= 0) {
            return null;
        }

        $taxable = round($total / (1 + $rate / 100), 2);
        $tax = round($total - $taxable, 2);
        $format = fn (float $value): string => rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');

        // With no address on file the supplier's own state applies (CGST + SGST), as at product checkout.
        if (PricingService::isSameState($subscription->gst_state, $sellerState)) {
            $cgst = round($tax / 2, 2);
            $lines = [
                'CGST ('.$format($rate / 2).'%)' => $cgst,
                'SGST ('.$format($rate / 2).'%)' => round($tax - $cgst, 2),
            ];
        } else {
            $lines = ['IGST ('.$format($rate).'%)' => $tax];
        }

        return [
            'rate' => $rate,
            'taxable' => $taxable,
            'tax' => $tax,
            'state' => $subscription->gst_state ?: $sellerState,
            'lines' => $lines,
        ];
    }
}
