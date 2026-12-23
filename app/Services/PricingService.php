<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Services\Loyalty\CoinRewardCalculator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class PricingService
{
    public static function isSameState(?string $shippingState, ?string $storeState = null): bool
    {
        $storeState = $storeState ?: (string) Setting::get('store_state', 'Gujarat');

        if (empty(trim((string) $shippingState))) {
            return true; // Default to same state if address not yet selected
        }

        $normalize = function (string $val): string {
            $val = strtolower(trim($val));
            $stateMap = [
                'gj' => 'gujarat',
                'mh' => 'maharashtra',
                'dl' => 'delhi',
                'rj' => 'rajasthan',
                'mp' => 'madhya pradesh',
                'up' => 'uttar pradesh',
                'ka' => 'karnataka',
                'tn' => 'tamil nadu',
                'wb' => 'west bengal',
                'pb' => 'punjab',
                'hr' => 'haryana',
            ];
            $clean = (string) preg_replace('/[^a-z0-9]/', '', $val);

            return $stateMap[$clean] ?? $clean;
        };

        return $normalize($shippingState) === $normalize($storeState);
    }

    public static function defaultTaxRate(): ?TaxRate
    {
        $rawId = Setting::get('default_tax_rate_id', '');
        $taxRateId = is_numeric($rawId) ? (int) $rawId : 0;
        if ($taxRateId <= 0) {
            return null;
        }

        return TaxRate::where('id', $taxRateId)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Resolves product tax rate and catalog tax treatment.
     *
     * Storefront one-time catalog prices pass catalogPriceIsInclusive=true. Callers
     * outside that path retain the existing explicit amountIncludesTax behavior.
     *
     * @return array{
     *   tax_rate: ?TaxRate,
     *   tax_percent: float,
     *   tax_code: ?string,
     *   show_in_checkout: bool,
     *   is_price_inclusive: bool
     * }
     */
    public static function resolveProductTaxProfile(Product $product, bool $catalogPriceIsInclusive = false): array
    {
        $product->loadMissing('taxRate');
        $taxRate = $product->taxRate;

        if ($taxRate && ($taxRate->is_active ?? true)) {
            return [
                'tax_rate' => $taxRate,
                'tax_percent' => max(0.0, (float) $taxRate->rate),
                'tax_code' => $taxRate->code,
                'show_in_checkout' => (bool) ($taxRate->show_in_checkout ?? true),
                'is_price_inclusive' => $catalogPriceIsInclusive,
            ];
        }

        $defaultRate = self::defaultTaxRate();
        if ($defaultRate && (float) $defaultRate->rate > 0) {
            return [
                'tax_rate' => $defaultRate,
                'tax_percent' => max(0.0, (float) $defaultRate->rate),
                'tax_code' => $defaultRate->code,
                'show_in_checkout' => false,
                'is_price_inclusive' => true,
            ];
        }

        return [
            'tax_rate' => null,
            'tax_percent' => 0.0,
            'tax_code' => null,
            'show_in_checkout' => true,
            'is_price_inclusive' => true,
        ];
    }

    /**
     * Pre-GST taxable value for one unit of a storefront product/variant, matching calculate() coin-earning base.
     */
    public static function taxableAmountForUnit(Product $product, ?ProductVariant $variant = null): float
    {
        $unitPrice = round((float) ($variant?->price ?? $product->base_price), 0);
        $taxProfile = self::resolveProductTaxProfile($product, catalogPriceIsInclusive: true);
        $taxPercent = $taxProfile['tax_percent'];

        if ($taxProfile['is_price_inclusive'] && $taxPercent > 0) {
            return round($unitPrice / (1 + ($taxPercent / 100)), 2);
        }

        return round($unitPrice, 2);
    }

    public function calculate(
        Collection $cartItems,
        ?Coupon $coupon = null,
        int $coinsToRedeem = 0,
        ?string $shippingState = null
    ): array {
        $subtotal = 0.0;
        $preDiscountTaxTotal = 0.0;
        $preDiscountGrossTotal = 0.0;
        $shippingTotal = 0.0;
        $lineItems = [];
        $maxCartDiscountAllowed = 0.0;
        $hasBottomPriceFloor = false;

        $storeState = (string) Setting::get('store_state', 'Gujarat');
        $isInterstate = ! self::isSameState($shippingState, $storeState);

        // Variables for what the user sees in the checkout breakdown
        $displaySubtotal = 0.0;
        $shownTaxOnSubtotal = 0.0;

        foreach ($cartItems as $cartItem) {
            /** @var Product $product */
            $product = $cartItem->product;
            if (! $product) {
                continue;
            }
            $variant = $cartItem->productVariant;
            $quantity = (int) $cartItem->quantity;
            $unitPrice = round((float) ($variant?->price ?? $product->base_price), 0);
            $lineCatalogTotal = $unitPrice * $quantity;

            // Storefront product and variant prices are customer-facing GST-inclusive prices.
            // Subscription plan pricing keeps its existing explicit amountIncludesTax contract.
            $taxProfile = self::resolveProductTaxProfile($product, catalogPriceIsInclusive: true);
            $taxPercent = $taxProfile['tax_percent'];
            $showGstInCheckout = $taxProfile['show_in_checkout'];
            $isPriceInclusive = $taxProfile['is_price_inclusive'];

            if ($isPriceInclusive) {
                // Catalog price is the whole-rupee GST-inclusive selling price.
                $linePayableInclGst = $lineCatalogTotal;
                $lineTax = $taxPercent > 0
                    ? ($lineCatalogTotal - ($lineCatalogTotal / (1 + ($taxPercent / 100))))
                    : 0.0;
                $lineSubTotal = $lineCatalogTotal - $lineTax;
                $displaySubtotal += $lineCatalogTotal;
                $displayUnitPrice = $unitPrice;
            } else {
                // Explicit TaxRate: catalog price is Ex-GST.
                $lineSubTotal = $lineCatalogTotal;
                $lineTax = $taxPercent > 0
                    ? ($lineSubTotal * $taxPercent) / 100
                    : 0.0;
                $linePayableInclGst = $lineSubTotal + $lineTax;

                if ($showGstInCheckout) {
                    $displaySubtotal += $lineSubTotal;
                    $shownTaxOnSubtotal += $lineTax;
                    $displayUnitPrice = $unitPrice;
                } else {
                    $displaySubtotal += ($lineSubTotal + $lineTax);
                    $displayUnitPrice = $unitPrice + ($unitPrice * $taxPercent) / 100;
                }
            }

            // Store-wide per-order shipping applies below (never per-unit product shipping).
            $lineShipping = 0.0;

            if ($isInterstate) {
                $lineCgst = 0.0;
                $lineSgst = 0.0;
                $lineIgst = $lineTax;
            } else {
                $lineCgst = round($lineTax / 2, 2);
                $lineSgst = round($lineTax - $lineCgst, 2);
                $lineIgst = 0.0;
            }

            // R1: coins earned for this line (informational). The order total is computed once, after the loop.
            $lineCoinsReward = CoinRewardCalculator::forAmount($lineSubTotal);

            // Update actual pre-discount totals
            $subtotal += $lineSubTotal;
            $preDiscountTaxTotal += $lineTax;
            $preDiscountGrossTotal += $linePayableInclGst;
            $shippingTotal += $lineShipping;

            // Enforce post-GST product/variant bottom price floor when configured.
            $bottomUnit = $product->effectiveBottomPrice($variant);
            if ($bottomUnit !== null) {
                $hasBottomPriceFloor = true;
                $lineFloor = min($linePayableInclGst, max(0.0, $bottomUnit) * $quantity);
                $lineDiscountRoom = max(0.0, $linePayableInclGst - $lineFloor);
            } else {
                $lineFloor = 0.0;
                $lineDiscountRoom = $linePayableInclGst;
            }
            $maxCartDiscountAllowed += $lineDiscountRoom;

            $lineItems[] = [
                'cart_item' => $cartItem,
                'quantity' => $quantity,
                'unit_price' => round($lineSubTotal / max(1, $quantity), 2),
                'catalog_unit_price' => round($unitPrice, 2),
                'display_unit_price' => round($displayUnitPrice, 0),
                'display_line_total' => round($displayUnitPrice * $quantity, 0),
                'gross_payable' => round($linePayableInclGst, 2),
                'pre_discount_taxable' => round($lineSubTotal, 2),
                'pre_discount_tax' => round($lineTax, 2),
                'line_floor' => round($lineFloor, 2),
                'discount_room' => round($lineDiscountRoom, 2),
                'discount_amount' => 0.0,
                'net_taxable_value' => round($lineSubTotal, 2),
                'net_line_total' => round($linePayableInclGst, 2),
                'tax_percent' => round($taxPercent, 2),
                'cgst_rate' => $isInterstate ? 0.0 : round($taxPercent / 2, 2),
                'sgst_rate' => $isInterstate ? 0.0 : round($taxPercent / 2, 2),
                'igst_rate' => $isInterstate ? round($taxPercent, 2) : 0.0,
                'tax_code' => $taxProfile['tax_code'],
                'tax_amount' => round($lineTax, 2),
                'cgst_amount' => round($lineCgst, 2),
                'sgst_amount' => round($lineSgst, 2),
                'igst_amount' => round($lineIgst, 2),
                'show_gst_in_checkout' => $showGstInCheckout,
                'is_inclusive_tax' => $isPriceInclusive || ! $showGstInCheckout,
                'shipping_amount' => round($lineShipping, 0),
                'coins_earned' => $lineCoinsReward,
            ];
        }

        // R1: coins earned = master % of the cart product total BEFORE coupon, coin and online-switch discounts.
        $totalCoinsEarned = CoinRewardCalculator::forAmount(round($subtotal, 2));

        // ══ COIN REDEMPTION LOGIC (R11: coins are applied FIRST) ══
        $coinDiscount = 0.0;
        $coinsRedeemed = 0;
        $discountPercent = (int) Setting::get(
            'loyalty_max_redemption_percent',
            Setting::get('loyalty_discount_percentage', 10),
        );
        $coinToCashRate = max(1, (int) Setting::get('loyalty_conversion_rate', 10));
        $isLoyaltyEnabled = (bool) Setting::get('loyalty_enabled', 1);

        // Max coins that can be redeemed: admin % of the pre-discount product payable total.
        $maxAllowedCoinDiscount = ($preDiscountGrossTotal * $discountPercent) / 100;
        $maxRedeemableCoins = (int) floor(max(0, min($maxAllowedCoinDiscount, $preDiscountGrossTotal)) * $coinToCashRate);
        $adminCoinCap = (int) Setting::get('loyalty_max_redeemable_coins', 0);
        if ($adminCoinCap > 0) {
            $maxRedeemableCoins = min($maxRedeemableCoins, $adminCoinCap);
        }

        $bottomPriceCapApplied = false;

        if ($isLoyaltyEnabled && $coinsToRedeem > 0) {
            $coinsRedeemed = min($coinsToRedeem, $maxRedeemableCoins);
            $coinDiscount = $coinsRedeemed / $coinToCashRate;

            if ($hasBottomPriceFloor && $coinDiscount > $maxCartDiscountAllowed) {
                $bottomPriceCapApplied = true;
                $cappedCoinDiscount = max(0.0, $maxCartDiscountAllowed);
                $coinsRedeemed = (int) floor($cappedCoinDiscount * $coinToCashRate);
                $coinDiscount = $coinsRedeemed / $coinToCashRate;
            }
        }

        // ══ COUPON LOGIC (R11: applied AFTER coins; percentage is on the full cart value) ══
        $discountTotal = 0.0;
        if ($coupon) {
            if ($coupon->discount_type === 'percentage') {
                // Percentage on the FULL displayed cart value, not on what is left after coins.
                $discountTotal = ($displaySubtotal * (float) $coupon->discount_value) / 100;
            } else {
                // Fixed amount: the full value, limited below to what is left to pay.
                $discountTotal = (float) $coupon->discount_value;
            }

            if ($coupon->max_discount_amount !== null) {
                $discountTotal = min($discountTotal, (float) $coupon->max_discount_amount);
            }

            // Safety cap: coins + coupon never exceed pre-discount payable product total.
            $maxCouponAfterCoins = max(0.0, $preDiscountGrossTotal - $coinDiscount);
            if ($hasBottomPriceFloor) {
                $floorRemainingAfterCoins = max(0.0, $maxCartDiscountAllowed - $coinDiscount);
                if ($discountTotal > min($maxCouponAfterCoins, $floorRemainingAfterCoins)) {
                    $bottomPriceCapApplied = true;
                }
                $maxCouponAfterCoins = min($maxCouponAfterCoins, $floorRemainingAfterCoins);
            }
            $discountTotal = min($discountTotal, $maxCouponAfterCoins);
        }

        // ══ TOTALS CALCULATION ══
        $displayTaxTotal = $shownTaxOnSubtotal;
        $roundedSubtotal = round($subtotal, 2);
        $roundedPreDiscountGross = round($preDiscountGrossTotal, 0);
        $roundedDiscountTotal = round($discountTotal, 0);
        $roundedCoinDiscount = round($coinDiscount, 0);

        $freeShippingThreshold = max(0.0, (float) Setting::get('free_shipping_threshold', 500));
        $flatShippingFee = max(0.0, (float) Setting::get('flat_shipping_fee', 0));
        $shippingThresholdBasis = (string) Setting::get('free_shipping_threshold_basis', 'subtotal');
        $shippingCheckAmount = $shippingThresholdBasis === 'payable'
            ? max(0.0, $roundedPreDiscountGross - $roundedDiscountTotal - $roundedCoinDiscount)
            : $roundedPreDiscountGross;

        if ($roundedPreDiscountGross <= 0) {
            $shippingTotal = 0.0;
        } elseif ($freeShippingThreshold > 0 && $shippingCheckAmount >= $freeShippingThreshold) {
            $shippingTotal = 0.0;
        } else {
            $shippingTotal = $flatShippingFee;
        }
        $roundedShippingTotal = round($shippingTotal, 0);

        if ($hasBottomPriceFloor) {
            $maxAllowedRoundedDiscount = max(0.0, floor($maxCartDiscountAllowed));
            if (($roundedDiscountTotal + $roundedCoinDiscount) > $maxAllowedRoundedDiscount) {
                $bottomPriceCapApplied = true;
                $roundedDiscountTotal = max(0.0, $maxAllowedRoundedDiscount - $roundedCoinDiscount);
                if ($roundedCoinDiscount > $maxAllowedRoundedDiscount) {
                    $roundedCoinDiscount = $maxAllowedRoundedDiscount;
                    $coinsRedeemed = (int) floor($roundedCoinDiscount * $coinToCashRate);
                    $roundedDiscountTotal = 0.0;
                }
            }
        }

        $displayCouponDiscount = $roundedDiscountTotal;
        $displayCoinDiscount = $roundedCoinDiscount;
        $displayDiscountTotal = $roundedDiscountTotal + $roundedCoinDiscount;

        $remainingBottomPriceDiscountRoom = $hasBottomPriceFloor
            ? max(0.0, $maxCartDiscountAllowed - ($roundedDiscountTotal + $roundedCoinDiscount))
            : null;

        $grandTotal = ($roundedPreDiscountGross + $roundedShippingTotal) - $roundedDiscountTotal - $roundedCoinDiscount;
        $grandTotal = max(0, $grandTotal);
        $unroundedGrandTotal = max(
            0,
            $preDiscountGrossTotal + $roundedShippingTotal - $roundedDiscountTotal - $roundedCoinDiscount
        );

        $pricing = [
            'line_items' => $lineItems,
            'subtotal' => $roundedSubtotal,
            'pre_discount_tax_total' => round($preDiscountTaxTotal, 2),
            'net_taxable_total' => $roundedSubtotal,
            'tax_total' => round($preDiscountTaxTotal, 2),
            'discount_total' => $roundedDiscountTotal,
            'coin_discount' => $roundedCoinDiscount,
            'coins_redeemed' => $coinsRedeemed,
            'max_redeemable_coins' => $maxRedeemableCoins,
            'coin_conversion_rate' => $coinToCashRate,
            'coin_max_redemption_percent' => $discountPercent,
            'coin_cap' => $adminCoinCap,
            'total_coins_earned' => $totalCoinsEarned,
            'display_subtotal' => round($displaySubtotal, 0),
            'display_tax_total' => round($displayTaxTotal, 0),
            'included_gst_total' => 0.0,
            'gst_display_mode' => 'exclusive',
            'display_discount_total' => round($displayDiscountTotal, 0),
            'display_coupon_discount' => round($displayCouponDiscount, 0),
            'display_coin_discount' => round($displayCoinDiscount, 0),
            'bottom_price_cap_applied' => $bottomPriceCapApplied,
            'max_discount_allowed' => round($maxCartDiscountAllowed, 2),
            'remaining_bottom_price_discount_room' => $remainingBottomPriceDiscountRoom !== null
                ? round($remainingBottomPriceDiscountRoom, 2)
                : null,
            'is_interstate' => $isInterstate,
            'tax_type' => $isInterstate ? 'IGST' : 'CGST+SGST',
            'store_state' => $storeState,
            'shipping_state' => $shippingState,
            'gst_total' => round($preDiscountTaxTotal, 2),
            'cgst_total' => $isInterstate ? 0.0 : round($preDiscountTaxTotal / 2, 2),
            'sgst_total' => $isInterstate ? 0.0 : round($preDiscountTaxTotal - round($preDiscountTaxTotal / 2, 2), 2),
            'igst_total' => $isInterstate ? round($preDiscountTaxTotal, 2) : 0.0,
            'shipping_total' => $roundedShippingTotal,
            'grand_total' => $grandTotal,
            'round_off' => round($grandTotal - $unroundedGrandTotal, 2),
        ];

        return $this->recomputePostDiscountTaxes($pricing);
    }

    /**
     * Recomputes GST on the final customer-payable amount after all discounts
     * (NB coins, coupons, and prepaid online-switch discount) per Section 15 CGST Act.
     *
     * @param  array<string, mixed>  $pricing
     * @return array<string, mixed>
     */
    private function recomputePostDiscountTaxes(array $pricing): array
    {
        $lineItems = $pricing['line_items'] ?? [];
        if ($lineItems === []) {
            return $pricing;
        }

        $isInterstate = (bool) ($pricing['is_interstate'] ?? false);
        $totalOrderDiscount = round(
            (float) ($pricing['discount_total'] ?? 0)
            + (float) ($pricing['coin_discount'] ?? 0)
            + (float) ($pricing['online_switch_discount'] ?? 0),
            2
        );

        $totalRoom = 0.0;
        $totalGross = 0.0;
        foreach ($lineItems as $li) {
            $totalRoom += max(0.0, (float) ($li['discount_room'] ?? $li['gross_payable'] ?? 0));
            $totalGross += max(0.0, (float) ($li['gross_payable'] ?? 0));
        }
        $totalOrderDiscount = min($totalOrderDiscount, $totalGross);

        $weightBase = $totalRoom > 0 ? $totalRoom : $totalGross;
        $allocatedSoFar = 0.0;
        $lastEligibleIndex = null;
        foreach ($lineItems as $idx => $li) {
            $w = $totalRoom > 0
                ? max(0.0, (float) ($li['discount_room'] ?? 0))
                : max(0.0, (float) ($li['gross_payable'] ?? 0));
            if ($w > 0) {
                $lastEligibleIndex = $idx;
            }
        }

        $netTaxableSum = 0.0;
        $netTaxSum = 0.0;
        $cgstSum = 0.0;
        $sgstSum = 0.0;
        $igstSum = 0.0;
        $includedGstSum = 0.0;
        $hasInclusive = false;
        $hasExclusiveShown = false;

        foreach ($lineItems as $idx => &$li) {
            $gross = max(0.0, (float) ($li['gross_payable'] ?? 0));
            $room = max(0.0, (float) ($li['discount_room'] ?? $gross));
            $rate = max(0.0, (float) ($li['tax_percent'] ?? 0));

            $lineDiscount = 0.0;
            if ($totalOrderDiscount > 0 && $weightBase > 0) {
                if ($idx === $lastEligibleIndex) {
                    $lineDiscount = round(max(0.0, min($gross, $totalOrderDiscount - $allocatedSoFar)), 2);
                } else {
                    $w = $totalRoom > 0 ? $room : $gross;
                    $lineDiscount = round(min($room, $totalOrderDiscount * ($w / $weightBase)), 2);
                    $allocatedSoFar += $lineDiscount;
                }
            }

            $netPayable = max(0.0, round($gross - $lineDiscount, 2));
            $isInclusiveLine = (bool) ($li['is_inclusive_tax'] ?? false);

            if ($isInclusiveLine) {
                $hasInclusive = true;
            } else {
                $hasExclusiveShown = true;
            }

            if ($lineDiscount <= 0.0001 && ! $isInclusiveLine && isset($li['pre_discount_taxable'], $li['pre_discount_tax'])) {
                $netTaxable = round((float) $li['pre_discount_taxable'], 2);
                $netTax = round((float) $li['pre_discount_tax'], 2);
            } elseif ($rate > 0 && $netPayable > 0) {
                $netTaxable = round($netPayable / (1 + ($rate / 100)), 2);
                $netTax = round($netPayable - $netTaxable, 2);
            } else {
                $netTaxable = $netPayable;
                $netTax = 0.0;
            }

            if ($isInterstate) {
                $lineCgst = 0.0;
                $lineSgst = 0.0;
                $lineIgst = $netTax;
            } else {
                $lineCgst = round($netTax / 2, 2);
                $lineSgst = round($netTax - $lineCgst, 2);
                $lineIgst = 0.0;
            }

            $qty = max(1, (int) ($li['quantity'] ?? 1));
            $li['discount_amount'] = $lineDiscount;
            $li['net_taxable_value'] = $netTaxable;
            $li['net_unit_price'] = round($netTaxable / $qty, 2);
            $li['net_line_total'] = $netPayable;
            $li['tax_amount'] = $netTax;
            $li['cgst_amount'] = $lineCgst;
            $li['sgst_amount'] = $lineSgst;
            $li['igst_amount'] = $lineIgst;

            $netTaxableSum += $netTaxable;
            $netTaxSum += $netTax;
            $cgstSum += $lineCgst;
            $sgstSum += $lineSgst;
            $igstSum += $lineIgst;
            if ($isInclusiveLine) {
                $includedGstSum += $netTax;
            }
        }
        unset($li);

        $pricing['line_items'] = $lineItems;
        $pricing['net_taxable_total'] = round($netTaxableSum, 2);
        $pricing['tax_total'] = round($netTaxSum, 2);
        $pricing['gst_total'] = round($netTaxSum, 2);
        $pricing['cgst_total'] = round($cgstSum, 2);
        $pricing['sgst_total'] = round($sgstSum, 2);
        $pricing['igst_total'] = round($igstSum, 2);
        $pricing['included_gst_total'] = round($includedGstSum, 2);
        $pricing['display_tax_total'] = round($netTaxSum, 2);
        $pricing['gst_display_mode'] = ($hasInclusive && $hasExclusiveShown)
            ? 'mixed'
            : ($hasInclusive ? 'inclusive' : 'exclusive');

        return $pricing;
    }

    /**
     * R9 + R10: payment-method adjustments, applied AFTER calculate() so the coupon/coin logic is untouched.
     *
     * - COD: adds the admin-set COD fee (non-taxable, earns no coins, never part of a refund)
     *   when `cod_fee_threshold` is 0 or order total <= `cod_fee_threshold`.
     * - Online + customer chose COD first in this checkout + setting on: subtracts the online-switch discount
     *   (flat ₹ or % of payable total, capped at the amount payable so total never goes below 0). COD fee is dropped.
     * - Method not given: nothing changes (existing callers keep today's totals).
     *
     * Always returns 'cod_fee' and 'online_switch_discount' (0 when not applicable).
     *
     * @param  array<string, mixed>  $pricing  result of calculate()
     * @return array<string, mixed>
     */
    public function applyPaymentMethodAdjustments(array $pricing, ?string $paymentMethod, bool $codWasSelected): array
    {
        $codFee = 0.0;
        $codFeeTax = 0.0;
        $switchDiscount = 0.0;
        $grandTotal = (float) ($pricing['grand_total'] ?? 0);
        $baseUnroundedGrandTotal = max(0.0, $grandTotal - (float) ($pricing['round_off'] ?? 0));

        // R8: COD is allowed up to and including the limit (order total before the COD fee). 0 = no limit.
        $codLimit = self::codLimitAmount();
        $codFeeThreshold = self::codFeeThreshold();
        $pricing['cod_limit'] = $codLimit;
        $pricing['cod_limit_exceeded'] = $codLimit > 0 && round($grandTotal, 2) > $codLimit;
        $pricing['cod_fee_threshold'] = $codFeeThreshold;

        if ($paymentMethod === 'cod') {
            if ($pricing['cod_limit_exceeded']) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Cash on Delivery is available only for orders up to ₹'.number_format($codLimit, 2).'. Please pay online.',
                ]);
            }

            $feeApplies = $codFeeThreshold <= 0 || round($grandTotal, 2) <= $codFeeThreshold;
            $codFee = $feeApplies ? self::codFeeAmount() : 0.0;
            $grandTotal += $codFee;
        } elseif (in_array($paymentMethod, ['cashfree', 'razorpay'], true)
            && $codWasSelected
            && self::onlineSwitchDiscountEnabled()) {
            $rawValue = self::onlineSwitchDiscountAmount();
            $computedDiscount = self::onlineSwitchDiscountType() === 'percentage'
                ? round((max(0.0, $grandTotal) * min(100.0, $rawValue)) / 100, 2)
                : $rawValue;

            $maxAllowedSwitch = max(0.0, $grandTotal);
            if (array_key_exists('remaining_bottom_price_discount_room', $pricing)
                && $pricing['remaining_bottom_price_discount_room'] !== null) {
                $room = max(0.0, (float) $pricing['remaining_bottom_price_discount_room']);
                if ($computedDiscount > $room) {
                    $pricing['bottom_price_cap_applied'] = true;
                }
                $maxAllowedSwitch = min($maxAllowedSwitch, $room);
            }

            $switchDiscount = min($computedDiscount, $maxAllowedSwitch);
            $grandTotal -= $switchDiscount;
        }

        $pricing['cod_fee'] = round($codFee, 2);
        $pricing['cod_fee_tax'] = 0.0;
        $pricing['online_switch_discount'] = round($switchDiscount, 2);
        $pricing['online_switch_discount_type'] = self::onlineSwitchDiscountType();
        $pricing['bottom_price_cap_applied'] = (bool) ($pricing['bottom_price_cap_applied'] ?? false);
        $unroundedGrandTotal = max(0.0, $baseUnroundedGrandTotal + $codFee - $switchDiscount);
        $pricing['grand_total'] = round($unroundedGrandTotal, 0);
        $pricing['round_off'] = round($pricing['grand_total'] - $unroundedGrandTotal, 2);

        // Recompute post-discount GST when online-switch discount reduced the payable amount.
        if ($switchDiscount > 0 && ! empty($pricing['line_items'])) {
            $pricing = $this->recomputePostDiscountTaxes($pricing);
        }

        // Potential prepaid switch savings for the COD-confirm nudge modal (computed without mutating totals).
        $preDiscountGrandTotal = max(0.0, (float) ($pricing['grand_total'] - $codFee + $switchDiscount));
        $potentialSwitchDiscount = 0.0;
        if (self::onlineSwitchDiscountEnabled()) {
            $rawSwitchValue = self::onlineSwitchDiscountAmount();
            $computedPotential = self::onlineSwitchDiscountType() === 'percentage'
                ? round(($preDiscountGrandTotal * min(100.0, $rawSwitchValue)) / 100, 2)
                : $rawSwitchValue;

            $maxSwitchRoom = $preDiscountGrandTotal;
            if (array_key_exists('remaining_bottom_price_discount_room', $pricing)
                && $pricing['remaining_bottom_price_discount_room'] !== null) {
                $maxSwitchRoom = min($maxSwitchRoom, max(0.0, (float) $pricing['remaining_bottom_price_discount_room']));
            }
            $potentialSwitchDiscount = round(min($computedPotential, $maxSwitchRoom), 2);
        }

        $potentialCodFeeSaved = round($codFee, 2);
        $potentialTotalSavings = round($potentialSwitchDiscount + $potentialCodFeeSaved, 2);
        $pricing['online_switch_offer'] = [
            'enabled' => self::onlineSwitchDiscountEnabled() && $potentialSwitchDiscount > 0,
            'type' => self::onlineSwitchDiscountType(),
            'amount' => self::onlineSwitchDiscountAmount(),
            'estimated_discount' => $potentialSwitchDiscount,
            'cod_fee_saved' => $potentialCodFeeSaved,
            'total_savings' => $potentialTotalSavings,
            'cod_total' => round($preDiscountGrandTotal + $potentialCodFeeSaved, 2),
            'prepaid_total' => max(0.0, round($preDiscountGrandTotal - $potentialSwitchDiscount, 2)),
        ];

        return $pricing;
    }

    /** R8: max order total for COD (Setting `cod_limit`, default 5000, 0 = no limit). */
    public static function codLimitAmount(): float
    {
        $raw = Setting::get('cod_limit', 5000);

        return is_numeric($raw) ? max(0.0, (float) $raw) : 5000.0;
    }

    /** Order total threshold (<= amount applies COD fee; 0 = apply COD fee to all COD orders). */
    public static function codFeeThreshold(): float
    {
        $raw = Setting::get('cod_fee_threshold', 0);

        return is_numeric($raw) ? max(0.0, (float) $raw) : 0.0;
    }

    /** R9: one admin-editable COD fee (Setting `cod_fee`, default 0). */
    public static function codFeeAmount(): float
    {
        $raw = Setting::get('cod_fee', 0);

        return is_numeric($raw) ? max(0.0, (float) $raw) : 0.0;
    }

    /** R10: on/off switch (Setting `online_switch_discount_enabled`, default off). */
    public static function onlineSwitchDiscountEnabled(): bool
    {
        return (string) Setting::get('online_switch_discount_enabled', '0') === '1';
    }

    /** Discount type (`flat` or `percentage`, default `flat`). */
    public static function onlineSwitchDiscountType(): string
    {
        $type = strtolower(trim((string) Setting::get('online_switch_discount_type', 'flat')));

        return $type === 'percentage' ? 'percentage' : 'flat';
    }

    /** R10: discount amount or percentage value (Setting `online_switch_discount_amount`, default 20). */
    public static function onlineSwitchDiscountAmount(): float
    {
        $raw = Setting::get('online_switch_discount_amount', 20);

        return is_numeric($raw) ? max(0.0, (float) $raw) : 0.0;
    }

    /**
     * Computes Indian GST breakdown (CGST+SGST intra-state or IGST inter-state) for a product subscription cycle.
     * When no TaxRate is configured on the product, the listed amount is treated as all-inclusive (0 extra GST).
     *
     * @return array{
     *   subtotal: float,
     *   tax_percent: float,
     *   tax_code: ?string,
     *   tax_amount: float,
     *   cgst_total: float,
     *   sgst_total: float,
     *   igst_total: float,
     *   grand_total: float,
     *   is_interstate: bool,
     *   hsn_code: string
     * }
     */
    public function calculateSubscriptionCharge(
        Product $product,
        float $amount,
        ?string $shippingState = null,
        bool $amountIncludesTax = false
    ): array {
        $taxProfile = self::resolveProductTaxProfile($product);
        $taxPercent = $taxProfile['tax_percent'];
        $effectiveAmountIncludesTax = $amountIncludesTax || $taxProfile['is_price_inclusive'];
        $isInterstate = ! self::isSameState($shippingState);

        $gross = max(0.0, round($amount, 2));
        if ($taxPercent > 0) {
            if ($effectiveAmountIncludesTax) {
                $subtotal = round($gross / (1 + ($taxPercent / 100)), 2);
                $taxAmount = round($gross - $subtotal, 2);
                $grandTotal = $gross;
            } else {
                $subtotal = $gross;
                $taxAmount = round(($subtotal * $taxPercent) / 100, 2);
                $grandTotal = round($subtotal + $taxAmount, 2);
            }
        } else {
            $subtotal = $gross;
            $taxAmount = 0.0;
            $grandTotal = $gross;
        }

        if ($isInterstate) {
            $cgst = 0.0;
            $sgst = 0.0;
            $igst = $taxAmount;
        } else {
            $cgst = round($taxAmount / 2, 2);
            $sgst = round($taxAmount - $cgst, 2);
            $igst = 0.0;
        }

        return [
            'subtotal' => $subtotal,
            'tax_percent' => $taxPercent,
            'tax_code' => $taxProfile['tax_code'],
            'tax_amount' => $taxAmount,
            'cgst_total' => $cgst,
            'sgst_total' => $sgst,
            'igst_total' => $igst,
            'grand_total' => $grandTotal,
            'is_interstate' => $isInterstate,
            'is_inclusive_tax' => $effectiveAmountIncludesTax,
            'hsn_code' => (string) ($product->hsn_code ?: '210690'),
        ];
    }
}
