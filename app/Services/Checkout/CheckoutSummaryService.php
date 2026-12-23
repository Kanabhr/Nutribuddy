<?php

namespace App\Services\Checkout;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use App\Services\PricingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CheckoutSummaryService
{
    /** R10: set when the logged-in customer actively picks COD; cleared when an order is placed or reset. */
    public const COD_SELECTED_SESSION_KEY = 'checkout_cod_selected';

    /** Explicit flag indicating the user chose to switch to Prepaid from the COD prompt. */
    public const PREPAID_SWITCH_CONFIRMED_SESSION_KEY = 'checkout_prepaid_switch_confirmed';

    public function __construct(private readonly PricingService $pricingService)
    {
    }

    public function forUser(User $user, array $validated): array
    {
        $coupon = $this->resolveCoupon($validated['coupon_code'] ?? null, $user->id);
        $cart = $this->resolveUserCart($user)
            ->load(['items.product.taxRate', 'items.product.primaryImage', 'items.product.images', 'items.productVariant']);

        abort_if($cart->items->isEmpty(), 422, 'Cart is empty.');

        // Always use the user's full balance — PricingService caps it to the allowed % automatically.
        // This makes coin redemption fully automatic without relying on client-sent values.
        $coinsToRedeem = (int) $user->coins_balance;

        $shippingState = null;
        $sameAsBilling = array_key_exists('shipping_same_as_billing', $validated)
            ? (bool) $validated['shipping_same_as_billing']
            : true;

        $resolvedAddressId = (! $sameAsBilling && ! empty($validated['address_id']))
            ? (int) $validated['address_id']
            : (! empty($validated['billing_address_id']) && $sameAsBilling
                ? (int) $validated['billing_address_id']
                : (! empty($validated['address_id']) ? (int) $validated['address_id'] : null));

        if ($resolvedAddressId) {
            $shippingState = \App\Models\CustomerAddress::where('user_id', $user->id)
                ->where('id', $resolvedAddressId)
                ->value('state');
        } elseif (! empty($validated['shipping_state'])) {
            $shippingState = (string) $validated['shipping_state'];
        } else {
            $shippingState = \App\Models\CustomerAddress::where('user_id', $user->id)
                ->where('is_default_shipping', true)
                ->value('state') ?? \App\Models\CustomerAddress::where('user_id', $user->id)->latest()->value('state');
        }

        $pricing = $this->pricingService->calculate($cart->items, $coupon, $coinsToRedeem, $shippingState);
        $this->assertCouponMinimum($coupon, (float) $pricing['subtotal']);

        // R9/R10: only when the client names a payment method. Without it the summary is unchanged.
        $paymentMethod = $validated['payment_method'] ?? null;
        if ($paymentMethod === 'cod' && (string) Setting::get('cod_enabled', '1') === '1') {
            // The customer actively selected COD (the page-load summary sends no payment_method).
            session()->put(self::COD_SELECTED_SESSION_KEY, true);
            session()->forget(self::PREPAID_SWITCH_CONFIRMED_SESSION_KEY);
        } elseif (in_array($paymentMethod, ['cashfree', 'razorpay'], true)
            && array_key_exists('switched_from_cod', $validated)) {
            if ((bool) $validated['switched_from_cod'] && (bool) session()->get(self::COD_SELECTED_SESSION_KEY, false)) {
                session()->put(self::PREPAID_SWITCH_CONFIRMED_SESSION_KEY, true);
            } else {
                // Direct online selection without accepting the switch prompt: never show switch discount.
                session()->forget([
                    self::COD_SELECTED_SESSION_KEY,
                    self::PREPAID_SWITCH_CONFIRMED_SESSION_KEY,
                ]);
            }
        }

        $codWasSelected = array_key_exists('switched_from_cod', $validated)
            ? (bool) session()->get(self::PREPAID_SWITCH_CONFIRMED_SESSION_KEY, false)
            : (bool) session()->get(self::COD_SELECTED_SESSION_KEY, false);

        $pricing = $this->pricingService->applyPaymentMethodAdjustments(
            $pricing,
            $paymentMethod,
            $codWasSelected
        );

        return [
            'cart' => $cart,
            'coupon' => $coupon,
            'pricing' => $pricing,
            'user_coins' => (int) $user->coins_balance,
            'checkout_token' => (string) Str::uuid(),
        ];
    }

    public function forGuest(array $items, ?string $couponCode = null, ?string $shippingState = null): array
    {
        $coupon = $this->resolveCoupon($couponCode, auth()->id());
        $cartItems = $this->guestCartItems($items);

        abort_if($cartItems->isEmpty(), 422, 'Cart is empty.');

        $pricing = $this->pricingService->calculate($cartItems, $coupon, 0, $shippingState);
        $this->assertCouponMinimum($coupon, (float) $pricing['subtotal']);

        return [
            'cart' => ['items' => $cartItems],
            'coupon' => $coupon,
            'pricing' => $pricing,
        ];
    }

    public function resolveCoupon(?string $couponCode, ?int $userId): ?Coupon
    {
        $couponCode = trim((string) $couponCode);
        if ($couponCode === '') {
            return null;
        }

        $coupon = Coupon::whereRaw('UPPER(code) = ?', [strtoupper($couponCode)])->first();
        abort_if(! $coupon, 422, 'Invalid or expired coupon code.');

        $coupon->assertUsableFor($userId);

        return $coupon;
    }

    public function assertCouponMinimum(?Coupon $coupon, float $subtotal): void
    {
        if ($coupon && $coupon->min_order_amount !== null && $subtotal < (float) $coupon->min_order_amount) {
            abort(422, 'Coupon minimum order amount not met.');
        }
    }

    private function resolveUserCart(User $user): Cart
    {
        return Cart::firstOrCreate(
            ['user_id' => $user->id],
            ['currency' => 'INR']
        );
    }

    private function guestCartItems(array $items): Collection
    {
        $cartItems = collect();

        foreach ($items as $item) {
            if (empty($item['product_id']) || empty($item['quantity'])) {
                continue;
            }

            $product = Product::with(['taxRate', 'primaryImage', 'images'])->find($item['product_id']);
            if (! $product) {
                continue;
            }

            $variant = null;
            if (! empty($item['product_variant_id'])) {
                $variant = ProductVariant::where('product_id', $product->id)
                    ->where('is_active', true)
                    ->find($item['product_variant_id']);
            }

            $cartItem = new CartItem([
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'quantity' => (int) $item['quantity'],
            ]);

            $cartItem->setRelation('product', $product);
            $cartItem->setRelation('productVariant', $variant);

            $cartItems->push($cartItem);
        }

        return $cartItems;
    }
}
