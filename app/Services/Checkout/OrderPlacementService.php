<?php

namespace App\Services\Checkout;

use App\Events\OrderPaid;
use App\Mail\OrderPlacedAdminMail;
use App\Mail\OrderPlacedCustomerMail;
use App\Models\Cart;
use App\Models\CheckoutIntent;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Services\Ecommerce\InvoiceNumberService;
use App\Services\Loyalty\CoinLedgerService;
use App\Services\Payments\RefundProcessingService;
use App\Services\PricingService;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class OrderPlacementService
{
    private readonly InvoiceNumberService $invoiceNumberService;

    private readonly CodOtpService $codOtpService;

    public function __construct(
        private readonly CheckoutSummaryService $checkoutSummaryService,
        private readonly PricingService $pricingService,
        ?InvoiceNumberService $invoiceNumberService = null,
        ?CodOtpService $codOtpService = null
    ) {
        $this->invoiceNumberService = $invoiceNumberService ?? new InvoiceNumberService;
        $this->codOtpService = $codOtpService ?? app(CodOtpService::class);
    }

    public function place(User $user, array $validated, ?callable $paymentCallback = null): array
    {
        $shippingAddress = CustomerAddress::where('user_id', $user->id)->findOrFail($validated['address_id']);
        $billingAddressId = (int) ($validated['billing_address_id'] ?? $shippingAddress->id);
        $sameAsBilling = (bool) ($validated['shipping_same_as_billing'] ?? ($billingAddressId === (int) $shippingAddress->id));
        $billingAddress = $sameAsBilling || $billingAddressId === (int) $shippingAddress->id
            ? $shippingAddress
            : CustomerAddress::where('user_id', $user->id)->findOrFail($billingAddressId);

        $paymentMethod = (string) ($validated['payment_method'] ?? 'cod');
        $coupon = $this->checkoutSummaryService->resolveCoupon($validated['coupon_code'] ?? null, $user->id);
        $checkoutToken = trim((string) ($validated['checkout_token'] ?? '')) ?: (string) Str::uuid();

        $existingOrder = Order::where('user_id', $user->id)
            ->where('checkout_token', $checkoutToken)
            ->first();

        if ($existingOrder) {
            return [
                'message' => 'Order already placed for this checkout request.',
                'order' => $existingOrder->load(['items', 'payments', 'statusHistories']),
            ];
        }

        if (in_array($paymentMethod, ['cashfree', 'razorpay'], true)) {
            return $this->initiateOnlineIntent(
                $user,
                $shippingAddress,
                $billingAddress,
                $sameAsBilling,
                $coupon,
                $validated,
                $checkoutToken,
                $paymentMethod,
                $paymentCallback
            );
        }

        $this->codOtpService->verifyOtp($user, $validated['cod_otp'] ?? null, (int) $shippingAddress->id);

        $order = DB::transaction(function () use ($user, $shippingAddress, $billingAddress, $sameAsBilling, $coupon, $validated, $checkoutToken) {
            if ($coupon) {
                $coupon = Coupon::query()->whereKey($coupon->id)->lockForUpdate()->firstOrFail();
            }

            $cart = $this->resolveUserCart($user)
                ->load(['items.product.taxRate', 'items.product.primaryImage', 'items.product.images', 'items.productVariant']);

            abort_if($cart->items->isEmpty(), 422, 'Cart is empty.');

            // Always use the user's full balance — PricingService caps it to the allowed % automatically.
            $coinsToRedeem = (int) $user->coins_balance;

            $pricing = $this->pricingService->calculate($cart->items, $coupon, $coinsToRedeem, $shippingAddress->state);
            // R9/R10: COD fee on COD orders; online-switch discount when COD was selected first in this checkout.
            $pricing = $this->pricingService->applyPaymentMethodAdjustments(
                $pricing,
                'cod',
                (bool) session()->get(CheckoutSummaryService::COD_SELECTED_SESSION_KEY, false)
            );
            $this->validateCouponRules($coupon, (float) $pricing['subtotal'], $user->id);
            $this->validateInventory($cart);

            $user->syncNameFromInput($billingAddress->full_name ?: $shippingAddress->full_name);
            $user->syncEmailIfEmpty($validated['customer_email'] ?? ($billingAddress->email ?: $shippingAddress->email));

            $order = $this->createOrder($user, $shippingAddress, $billingAddress, $sameAsBilling, $coupon, $pricing, $validated, $checkoutToken);
            $this->recordRedeemedCoins($order, $user);
            $this->createOrderItems($order, $this->serializeLineItems($pricing['line_items']));
            $this->createPayment($order);
            $this->recordCouponUsage($order, $coupon, $user);
            $this->recordStatusHistory($order, $user);

            $cart->items()->delete();

            return $order->load(['items', 'payments', 'statusHistories']);
        });

        // R10: the "customer picked COD first" flags only live for one checkout.
        session()->forget([
            CheckoutSummaryService::COD_SELECTED_SESSION_KEY,
            CheckoutSummaryService::PREPAID_SWITCH_CONFIRMED_SESSION_KEY,
        ]);

        $this->sendOrderMails($order);
        $this->notifyAdmins($order);

        return [
            'message' => 'Order placed successfully.',
            'order' => $order,
        ];
    }

    private function initiateOnlineIntent(
        User $user,
        CustomerAddress $shippingAddress,
        CustomerAddress $billingAddress,
        bool $sameAsBilling,
        ?Coupon $coupon,
        array $validated,
        string $checkoutToken,
        string $paymentMethod,
        ?callable $paymentCallback
    ): array {
        $intent = DB::transaction(function () use ($user, $shippingAddress, $billingAddress, $sameAsBilling, $coupon, $validated, $checkoutToken, $paymentMethod) {
            if ($coupon) {
                $coupon = Coupon::query()->whereKey($coupon->id)->lockForUpdate()->firstOrFail();
            }

            $cart = $this->resolveUserCart($user)
                ->load(['items.product.taxRate', 'items.product.primaryImage', 'items.product.images', 'items.productVariant']);

            abort_if($cart->items->isEmpty(), 422, 'Cart is empty.');

            $coinsToRedeem = (int) $user->coins_balance;
            $codSelectedFirst = (bool) session()->get(CheckoutSummaryService::COD_SELECTED_SESSION_KEY, false);

            $pricing = $this->pricingService->calculate($cart->items, $coupon, $coinsToRedeem, $shippingAddress->state);
            $pricing = $this->pricingService->applyPaymentMethodAdjustments($pricing, $paymentMethod, $codSelectedFirst);

            $this->validateCouponRules($coupon, (float) $pricing['subtotal'], $user->id);
            $this->validateInventory($cart);

            $user->syncNameFromInput($billingAddress->full_name ?: $shippingAddress->full_name);
            $user->syncEmailIfEmpty($validated['customer_email'] ?? ($billingAddress->email ?: $shippingAddress->email));

            $serializedLines = $this->serializeLineItems($pricing['line_items']);
            $snapshotPricing = array_diff_key($pricing, ['line_items' => true]);

            $existing = CheckoutIntent::query()
                ->where('user_id', $user->id)
                ->where('uuid', $checkoutToken)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->status === 'completed' && $existing->order_id) {
                return $existing;
            }

            if ($existing
                && $existing->status === 'initiated'
                && $existing->payment_method === $paymentMethod
                && abs((float) $existing->amount - (float) $pricing['grand_total']) < 0.01) {
                return $existing;
            }

            $intentUuid = ($existing && $existing->status !== 'initiated') ? (string) Str::uuid() : $checkoutToken;
            $gatewayRef = 'CHK-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
            $customerEmail = ($validated['customer_email'] ?? null)
                ?: ($billingAddress->email ?: ($shippingAddress->email ?: $user->email));

            return CheckoutIntent::create([
                'uuid' => $intentUuid,
                'user_id' => $user->id,
                'payment_method' => $paymentMethod,
                'status' => 'initiated',
                'gateway_order_ref' => $gatewayRef,
                'amount' => $pricing['grand_total'],
                'currency' => 'INR',
                'expires_at' => now()->addHours(2),
                'payload_snapshot' => [
                    'shipping_address_id' => $shippingAddress->id,
                    'billing_address_id' => $billingAddress->id,
                    'shipping_same_as_billing' => $sameAsBilling && (int) $billingAddress->id === (int) $shippingAddress->id,
                    'shipping_snapshot' => $shippingAddress->only([
                        'full_name', 'phone', 'email', 'address_line_1', 'address_line_2',
                        'landmark', 'city', 'state', 'postal_code', 'country',
                    ]),
                    'billing_snapshot' => $billingAddress->only([
                        'full_name', 'phone', 'email', 'address_line_1', 'address_line_2',
                        'landmark', 'city', 'state', 'postal_code', 'country',
                    ]),
                    'coupon_id' => $coupon?->id,
                    'coupon_code' => $coupon?->code,
                    'coupon_meta' => $coupon?->only(['id', 'code', 'discount_type', 'discount_value']),
                    'customer_email' => $customerEmail,
                    'customer_gstin' => $validated['customer_gstin'] ?? null,
                    'customer_note' => $validated['customer_note'] ?? null,
                    'cod_selected_first' => $codSelectedFirst,
                    'pricing' => $snapshotPricing,
                    'line_items' => $serializedLines,
                ],
            ]);
        });

        if ($intent->status === 'completed' && $intent->order) {
            return [
                'message' => 'Order already placed for this checkout request.',
                'order' => $intent->order->load(['items', 'payments', 'statusHistories']),
            ];
        }

        if ($paymentCallback) {
            try {
                $paymentCallback($intent);
            } catch (\Throwable $e) {
                $intent->forceFill([
                    'status' => 'failed',
                    'failure_reason' => mb_substr($e->getMessage(), 0, 500),
                ])->save();

                throw $e;
            }
        }

        return [
            'message' => ucfirst($paymentMethod).' payment initiated.',
            'intent_uuid' => $intent->uuid,
            'gateway_order_ref' => $intent->gateway_order_ref,
            'amount' => (float) $intent->amount,
        ];
    }

    /**
     * Converts a paid CheckoutIntent into a persisted Order atomically and clears the user's cart.
     *
     * @param  array{gateway_order_id?: ?string, gateway_payment_id?: ?string, gateway_payload?: array<string, mixed>, notes?: string}  $gatewayData
     * @return array{status: 'completed'|'stock_conflict', order?: Order, intent: CheckoutIntent, already_completed?: bool, message?: string}
     */
    public function finalizePaidIntent(CheckoutIntent $intent, string $provider, array $gatewayData = []): array
    {
        $result = DB::transaction(function () use ($intent, $provider, $gatewayData): array {
            $lockedIntent = CheckoutIntent::query()->whereKey($intent->id)->lockForUpdate()->firstOrFail();

            if ($lockedIntent->status === 'completed' && $lockedIntent->order_id) {
                $existingOrder = Order::with(['items', 'payments', 'statusHistories'])->findOrFail($lockedIntent->order_id);

                return [
                    'status' => 'completed',
                    'order' => $existingOrder,
                    'intent' => $lockedIntent,
                    'already_completed' => true,
                ];
            }

            if ($lockedIntent->status === 'stock_conflict') {
                return [
                    'status' => 'stock_conflict',
                    'intent' => $lockedIntent,
                    'message' => $lockedIntent->failure_reason ?: 'Item went out of stock during payment; refund required.',
                ];
            }

            $user = User::query()->whereKey($lockedIntent->user_id)->lockForUpdate()->firstOrFail();
            $snapshot = $lockedIntent->payload_snapshot ?? [];
            $lineItems = is_array($snapshot['line_items'] ?? null) ? $snapshot['line_items'] : [];
            $pricing = is_array($snapshot['pricing'] ?? null) ? $snapshot['pricing'] : [];
            $couponId = ! empty($snapshot['coupon_id']) ? (int) $snapshot['coupon_id'] : null;
            $coupon = $couponId ? Coupon::query()->whereKey($couponId)->lockForUpdate()->first() : null;

            $demands = array_map(fn (array $line) => [
                'product_id' => (int) ($line['product_id'] ?? 0),
                'variant_id' => ! empty($line['product_variant_id']) ? (int) $line['product_variant_id'] : null,
                'quantity' => (int) ($line['quantity'] ?? 1),
                'label' => (string) ($line['product_name'] ?? 'Item'),
            ], $lineItems);

            try {
                app(StockService::class)->assertLineDemandsAvailable($demands, true);
            } catch (HttpException $exception) {
                $conflictReason = 'Stock depleted during online payment: '.$exception->getMessage();
                $lockedIntent->forceFill([
                    'status' => 'stock_conflict',
                    'failure_reason' => $conflictReason,
                    'payload_snapshot' => array_merge($snapshot, ['conflict_gateway_meta' => $gatewayData]),
                ])->save();

                Log::critical('Online checkout paid after stock ran out — queuing automated gateway refund.', [
                    'intent_id' => $lockedIntent->id,
                    'gateway_order_ref' => $lockedIntent->gateway_order_ref,
                    'provider' => $provider,
                    'gateway_payment_id' => $gatewayData['gateway_payment_id'] ?? null,
                    'amount' => $lockedIntent->amount,
                    'reason' => $conflictReason,
                ]);

                DB::afterCommit(function () use ($lockedIntent, $provider, $gatewayData): void {
                    try {
                        app(RefundProcessingService::class)->initiateForStockConflictIntent($lockedIntent, $provider, $gatewayData);
                    } catch (\Throwable $refundException) {
                        Log::error('Failed to auto-queue stock_conflict refund.', [
                            'intent_id' => $lockedIntent->id,
                            'message' => $refundException->getMessage(),
                        ]);
                    }
                });

                return [
                    'status' => 'stock_conflict',
                    'intent' => $lockedIntent->fresh(),
                    'message' => 'Payment was captured, but one or more items sold out before confirmation. An automatic refund has been queued to your payment method.',
                ];
            }

            $shippingSnap = is_array($snapshot['shipping_snapshot'] ?? null) ? $snapshot['shipping_snapshot'] : [];
            $billingSnap = is_array($snapshot['billing_snapshot'] ?? null) ? $snapshot['billing_snapshot'] : $shippingSnap;
            $billingAddrModel = ! empty($snapshot['billing_address_id'])
                ? CustomerAddress::where('user_id', $user->id)->find($snapshot['billing_address_id'])
                : null;
            $shippingAddrModel = ! empty($snapshot['shipping_address_id'])
                ? CustomerAddress::where('user_id', $user->id)->find($snapshot['shipping_address_id'])
                : null;

            $shippingName = $shippingAddrModel?->full_name ?: ($shippingSnap['full_name'] ?? $user->name);
            $billingName = $billingAddrModel?->full_name ?: ($billingSnap['full_name'] ?? $shippingName);
            $user->syncNameFromInput($billingName ?: $shippingName);
            $user->syncEmailIfEmpty($snapshot['customer_email'] ?? ($billingSnap['email'] ?? ($shippingSnap['email'] ?? null)));

            $coinsRedeemed = min((int) ($pricing['coins_redeemed'] ?? 0), max(0, (int) $user->coins_balance));

            $order = Order::create([
                'order_number' => $lockedIntent->gateway_order_ref ?: $this->generateOrderNumber(),
                'invoice_number' => $this->invoiceNumberService->generateNextInvoiceNumber(),
                'checkout_token' => $lockedIntent->uuid,
                'user_id' => $user->id,
                'coupon_id' => $coupon?->id,
                'coupon_code' => $snapshot['coupon_code'] ?? $coupon?->code,
                'status' => 'confirmed',
                'fulfillment_status' => 'unfulfilled',
                'payment_status' => 'paid',
                'payment_method' => $provider,
                'currency' => $lockedIntent->currency ?: 'INR',
                'customer_name' => $billingName,
                'customer_email' => $snapshot['customer_email'] ?? $user->email,
                'customer_phone' => $billingAddrModel?->phone ?: ($billingSnap['phone'] ?? ($shippingSnap['phone'] ?? $user->phone)),
                'customer_gstin' => $snapshot['customer_gstin'] ?? null,
                'shipping_name' => $shippingName,
                'shipping_phone' => $shippingAddrModel?->phone ?: ($shippingSnap['phone'] ?? $user->phone),
                'shipping_address_line_1' => $shippingAddrModel?->address_line_1 ?: ($shippingSnap['address_line_1'] ?? ''),
                'shipping_address_line_2' => $shippingAddrModel?->address_line_2 ?: ($shippingSnap['address_line_2'] ?? null),
                'shipping_landmark' => $shippingAddrModel?->landmark ?: ($shippingSnap['landmark'] ?? null),
                'shipping_city' => $shippingAddrModel?->city ?: ($shippingSnap['city'] ?? ''),
                'shipping_state' => $shippingAddrModel?->state ?: ($shippingSnap['state'] ?? ''),
                'shipping_postal_code' => $shippingAddrModel?->postal_code ?: ($shippingSnap['postal_code'] ?? ''),
                'shipping_country' => $shippingAddrModel?->country ?: ($shippingSnap['country'] ?? 'India'),
                'billing_address_id' => $snapshot['billing_address_id'] ?? null,
                'billing_same_as_shipping' => (bool) ($snapshot['shipping_same_as_billing'] ?? true),
                'billing_name' => $billingName,
                'billing_phone' => $billingAddrModel?->phone ?: ($billingSnap['phone'] ?? ($shippingSnap['phone'] ?? $user->phone)),
                'billing_address_line_1' => $billingAddrModel?->address_line_1 ?: ($billingSnap['address_line_1'] ?? ''),
                'billing_address_line_2' => $billingAddrModel?->address_line_2 ?: ($billingSnap['address_line_2'] ?? null),
                'billing_landmark' => $billingAddrModel?->landmark ?: ($billingSnap['landmark'] ?? null),
                'billing_city' => $billingAddrModel?->city ?: ($billingSnap['city'] ?? ''),
                'billing_state' => $billingAddrModel?->state ?: ($billingSnap['state'] ?? ''),
                'billing_postal_code' => $billingAddrModel?->postal_code ?: ($billingSnap['postal_code'] ?? ''),
                'billing_country' => $billingAddrModel?->country ?: ($billingSnap['country'] ?? 'India'),
                'subtotal' => $pricing['net_taxable_total'] ?? ($pricing['subtotal'] ?? 0),
                'tax_total' => $pricing['tax_total'] ?? 0,
                'gst_total' => $pricing['gst_total'] ?? 0,
                'cgst_total' => $pricing['cgst_total'] ?? 0,
                'sgst_total' => $pricing['sgst_total'] ?? 0,
                'igst_total' => $pricing['igst_total'] ?? 0,
                'discount_total' => $pricing['discount_total'] ?? 0,
                'coins_redeemed' => $coinsRedeemed,
                'coin_discount' => $pricing['coin_discount'] ?? 0,
                'shipping_total' => $pricing['shipping_total'] ?? 0,
                'grand_total' => $lockedIntent->amount,
                'customer_note' => $snapshot['customer_note'] ?? null,
                'placed_at' => now(),
                'pricing_snapshot' => [
                    'coupon' => $snapshot['coupon_meta'] ?? $coupon?->only(['id', 'code', 'discount_type', 'discount_value']),
                    'coins_earned' => $pricing['total_coins_earned'] ?? 0,
                    'post_discount_tax_engine' => true,
                    'pre_discount_subtotal' => (float) ($pricing['subtotal'] ?? 0),
                    'display_subtotal' => (float) ($pricing['display_subtotal'] ?? 0),
                    'pre_discount_tax_total' => (float) ($pricing['pre_discount_tax_total'] ?? 0),
                    'included_gst_total' => (float) ($pricing['included_gst_total'] ?? 0),
                    'gst_display_mode' => (string) ($pricing['gst_display_mode'] ?? 'exclusive'),
                    'round_off' => (float) ($pricing['round_off'] ?? 0),
                    'cod_fee' => 0.0,
                    'cod_fee_tax' => 0.0,
                    'online_switch_discount' => (float) ($pricing['online_switch_discount'] ?? 0),
                ],
            ]);

            $this->recordRedeemedCoins($order, $user);
            $this->createOrderItems($order, $lineItems);

            Payment::create([
                'order_id' => $order->id,
                'provider' => $provider,
                'transaction_type' => 'capture',
                'status' => 'success',
                'currency' => $order->currency ?: 'INR',
                'amount' => $order->grand_total,
                'gateway_order_id' => $gatewayData['gateway_order_id'] ?? $lockedIntent->razorpay_order_id ?? $lockedIntent->gateway_order_ref,
                'gateway_payment_id' => $gatewayData['gateway_payment_id'] ?? null,
                'gateway_payload' => $gatewayData['gateway_payload'] ?? [],
                'paid_at' => now(),
                'notes' => $gatewayData['notes'] ?? ucfirst($provider).' payment successful',
            ]);

            $this->recordCouponUsage($order, $coupon, $user);

            $order->statusHistories()->create([
                'from_status' => 'pending',
                'to_status' => 'confirmed',
                'from_fulfillment_status' => null,
                'to_fulfillment_status' => 'unfulfilled',
                'updated_by' => $user->id,
                'note' => ucfirst($provider).' payment confirmed and order placed.',
            ]);

            $lockedIntent->forceFill([
                'status' => 'completed',
                'order_id' => $order->id,
                'completed_at' => now(),
            ])->save();

            $this->resolveUserCart($user)->items()->delete();

            return [
                'status' => 'completed',
                'order' => $order->load(['items', 'payments', 'statusHistories']),
                'intent' => $lockedIntent->fresh(),
                'already_completed' => false,
            ];
        });

        if ($result['status'] === 'completed' && empty($result['already_completed']) && ! empty($result['order'])) {
            session()->forget([
                CheckoutSummaryService::COD_SELECTED_SESSION_KEY,
                CheckoutSummaryService::PREPAID_SWITCH_CONFIRMED_SESSION_KEY,
            ]);

            $order = $result['order'];
            Event::dispatch(new OrderPaid($order));
            $this->sendOrderMails($order);
            $this->notifyAdmins($order);
        }

        return $result;
    }

    private function resolveUserCart(User $user): Cart
    {
        return Cart::firstOrCreate(
            ['user_id' => $user->id],
            ['currency' => 'INR']
        );
    }

    private function validateCouponRules(?Coupon $coupon, float $subtotal, int $userId): void
    {
        if (! $coupon) {
            return;
        }

        $this->checkoutSummaryService->assertCouponMinimum($coupon, $subtotal);

        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            abort(422, 'Coupon usage limit reached.');
        }

        $userUsageCount = CouponUsage::where('coupon_id', $coupon->id)->where('user_id', $userId)->count();
        if ($coupon->usage_limit_per_user !== null && $userUsageCount >= $coupon->usage_limit_per_user) {
            abort(422, 'Coupon usage limit reached for this user.');
        }
    }

    private function validateInventory(Cart $cart): void
    {
        $cart->loadMissing('items.product');
        $demands = $cart->items->map(fn ($item) => [
            'product_id' => (int) $item->product_id,
            'variant_id' => $item->product_variant_id ? (int) $item->product_variant_id : null,
            'quantity' => (int) $item->quantity,
            'label' => $item->product?->name ?? 'Cart item',
        ])->all();

        app(StockService::class)->assertLineDemandsAvailable($demands, true);
    }

    /**
     * Converts PricingService line items (with Eloquent models) into scalar snapshots for intent persistence.
     *
     * @param  array<int, array<string, mixed>>  $lineItems
     * @return array<int, array<string, mixed>>
     */
    private function serializeLineItems(array $lineItems): array
    {
        return array_map(function (array $lineItem): array {
            $cartItem = $lineItem['cart_item'];
            $product = $cartItem->product;
            $variant = $cartItem->productVariant;

            return [
                'product_id' => (int) $product->id,
                'product_variant_id' => $variant?->id ? (int) $variant->id : null,
                'product_name' => $variant ? "{$product->name} - {$variant->name}" : $product->name,
                'sku' => $variant?->sku ?? $product->sku,
                'quantity' => (int) $lineItem['quantity'],
                'unit_price' => (float) ($lineItem['net_unit_price'] ?? $lineItem['unit_price']),
                'tax_percent' => (float) $lineItem['tax_percent'],
                'tax_code' => $lineItem['tax_code'],
                'tax_amount' => (float) $lineItem['tax_amount'],
                'discount_amount' => (float) ($lineItem['discount_amount'] ?? 0),
                'net_taxable_value' => (float) ($lineItem['net_taxable_value'] ?? ($lineItem['unit_price'] * $lineItem['quantity'])),
                'gross_payable' => $lineItem['gross_payable'] ?? null,
                'pre_discount_taxable' => $lineItem['pre_discount_taxable'] ?? null,
                'is_inclusive_tax' => (bool) ($lineItem['is_inclusive_tax'] ?? false),
                'product_slug' => $product->slug,
                'variant_name' => $variant?->name,
                'variant_attributes' => $variant?->attributes,
                'hsn_code' => $product->hsn_code,
            ];
        }, $lineItems);
    }

    private function createOrder(
        User $user,
        CustomerAddress $shippingAddress,
        CustomerAddress $billingAddress,
        bool $billingSameAsShipping,
        ?Coupon $coupon,
        array $pricing,
        array $validated,
        string $checkoutToken
    ): Order {
        $customerEmail = ($validated['customer_email'] ?? null)
            ?: ($billingAddress->email ?: ($shippingAddress->email ?: $user->email));

        return Order::create([
            'order_number' => $this->generateOrderNumber(),
            'invoice_number' => $this->invoiceNumberService->generateNextInvoiceNumber(),
            'checkout_token' => $checkoutToken,
            'user_id' => $user->id,
            'coupon_id' => $coupon?->id,
            'coupon_code' => $coupon?->code,
            'status' => 'pending',
            'fulfillment_status' => 'unfulfilled',
            'payment_status' => 'pending',
            'payment_method' => $validated['payment_method'],
            'currency' => 'INR',
            'customer_name' => $billingAddress->full_name ?: $shippingAddress->full_name,
            'customer_email' => $customerEmail,
            'customer_phone' => $billingAddress->phone ?: $shippingAddress->phone,
            'customer_gstin' => $validated['customer_gstin'] ?? null,
            'shipping_name' => $shippingAddress->full_name,
            'shipping_phone' => $shippingAddress->phone,
            'shipping_address_line_1' => $shippingAddress->address_line_1,
            'shipping_address_line_2' => $shippingAddress->address_line_2,
            'shipping_landmark' => $shippingAddress->landmark,
            'shipping_city' => $shippingAddress->city,
            'shipping_state' => $shippingAddress->state,
            'shipping_postal_code' => $shippingAddress->postal_code,
            'shipping_country' => $shippingAddress->country,
            'billing_address_id' => $billingAddress->id,
            'billing_same_as_shipping' => $billingSameAsShipping && (int) $billingAddress->id === (int) $shippingAddress->id,
            'billing_name' => $billingAddress->full_name,
            'billing_phone' => $billingAddress->phone,
            'billing_address_line_1' => $billingAddress->address_line_1,
            'billing_address_line_2' => $billingAddress->address_line_2,
            'billing_landmark' => $billingAddress->landmark,
            'billing_city' => $billingAddress->city,
            'billing_state' => $billingAddress->state,
            'billing_postal_code' => $billingAddress->postal_code,
            'billing_country' => $billingAddress->country,
            'subtotal' => $pricing['net_taxable_total'] ?? $pricing['subtotal'],
            'tax_total' => $pricing['tax_total'],
            'gst_total' => $pricing['gst_total'],
            'cgst_total' => $pricing['cgst_total'],
            'sgst_total' => $pricing['sgst_total'],
            'igst_total' => $pricing['igst_total'],
            'discount_total' => $pricing['discount_total'],
            'coins_redeemed' => $pricing['coins_redeemed'],
            'coin_discount' => $pricing['coin_discount'],
            'shipping_total' => $pricing['shipping_total'],
            'grand_total' => $pricing['grand_total'],
            'customer_note' => $validated['customer_note'] ?? null,
            'placed_at' => now(),
            'cod_verified_at' => ($validated['payment_method'] ?? null) === 'cod' ? now() : null,
            'pricing_snapshot' => [
                'line_items' => $pricing['line_items'],
                'coupon' => $coupon?->only(['id', 'code', 'discount_type', 'discount_value']),
                'coins_earned' => $pricing['total_coins_earned'],
                'post_discount_tax_engine' => true,
                'pre_discount_subtotal' => (float) ($pricing['subtotal'] ?? 0),
                'display_subtotal' => (float) ($pricing['display_subtotal'] ?? 0),
                'pre_discount_tax_total' => (float) ($pricing['pre_discount_tax_total'] ?? 0),
                'included_gst_total' => (float) ($pricing['included_gst_total'] ?? 0),
                'gst_display_mode' => (string) ($pricing['gst_display_mode'] ?? 'exclusive'),
                'round_off' => (float) ($pricing['round_off'] ?? 0),
                // R9/R10: stored in the snapshot (no orders columns). Read with data_get(..., 0) for old orders.
                'cod_fee' => (float) ($pricing['cod_fee'] ?? 0),
                'cod_fee_tax' => (float) ($pricing['cod_fee_tax'] ?? 0),
                'online_switch_discount' => (float) ($pricing['online_switch_discount'] ?? 0),
            ],
        ]);
    }

    private function recordRedeemedCoins(Order $order, User $user): void
    {
        if ($order->coins_redeemed > 0) {
            // R6: spends Available coins only, oldest first.
            app(CoinLedgerService::class)->spend($user, (int) $order->coins_redeemed, $order);
        }
    }

    private function createOrderItems(Order $order, array $lineItems): void
    {
        foreach ($lineItems as $lineItem) {
            $order->items()->create([
                'product_id' => $lineItem['product_id'],
                'product_variant_id' => $lineItem['product_variant_id'] ?? null,
                'product_name' => $lineItem['product_name'],
                'sku' => $lineItem['sku'],
                'quantity' => $lineItem['quantity'],
                'unit_price' => $lineItem['unit_price'],
                'tax_percent' => $lineItem['tax_percent'],
                'tax_code' => $lineItem['tax_code'],
                'tax_amount' => $lineItem['tax_amount'],
                'gst_amount' => $lineItem['tax_amount'],
                'discount_amount' => $lineItem['discount_amount'] ?? 0,
                'line_total' => $lineItem['net_taxable_value'],
                'item_snapshot' => [
                    'product_slug' => $lineItem['product_slug'] ?? null,
                    'variant_name' => $lineItem['variant_name'] ?? null,
                    'variant_attributes' => $lineItem['variant_attributes'] ?? null,
                    'hsn_code' => $lineItem['hsn_code'] ?? null,
                    'net_taxable_value' => $lineItem['net_taxable_value'] ?? null,
                    'gross_line_total' => $lineItem['gross_payable'] ?? null,
                    'pre_discount_taxable' => $lineItem['pre_discount_taxable'] ?? null,
                    'tax_mode' => ($lineItem['is_inclusive_tax'] ?? false) ? 'inclusive' : 'exclusive',
                ],
            ]);
        }
    }

    private function createPayment(Order $order): void
    {
        $provider = in_array($order->payment_method, ['cashfree', 'razorpay'], true) ? $order->payment_method : 'cod';

        Payment::create([
            'order_id' => $order->id,
            'provider' => $provider,
            'transaction_type' => 'capture',
            'status' => in_array($provider, ['cashfree', 'razorpay'], true) ? 'initiated' : 'pending',
            'currency' => 'INR',
            'amount' => $order->grand_total,
            'notes' => $provider === 'cod' ? 'Cash on Delivery' : ucfirst($provider).' payment initiated',
        ]);
    }

    private function recordCouponUsage(Order $order, ?Coupon $coupon, User $user): void
    {
        if (! $coupon) {
            return;
        }

        $coupon->increment('used_count');
        CouponUsage::create([
            'coupon_id' => $coupon->id,
            'user_id' => $user->id,
            'order_id' => $order->id,
        ]);
    }

    private function recordStatusHistory(Order $order, User $user): void
    {
        $note = $order->payment_method === 'cod'
            ? 'Order placed by customer via Cash on Delivery (OTP verified).'
            : 'Order placed by customer.';

        $order->statusHistories()->create([
            'from_status' => null,
            'to_status' => 'pending',
            'from_fulfillment_status' => null,
            'to_fulfillment_status' => 'unfulfilled',
            'updated_by' => $user->id,
            'note' => $note,
        ]);
    }

    private function generateOrderNumber(): string
    {
        return 'NB'.now()->format('Ymd').strtoupper(Str::random(6));
    }

    private function sendOrderMails(Order $order): void
    {
        if ($order->customer_email) {
            Mail::to($order->customer_email)->queue(new OrderPlacedCustomerMail($order));
        }

        $adminEmails = User::where('role', 'admin')
            ->whereNotNull('email')
            ->pluck('email')
            ->all();

        foreach ($adminEmails as $adminEmail) {
            Mail::to($adminEmail)->queue(new OrderPlacedAdminMail($order));
        }
    }

    private function notifyAdmins(Order $order): void
    {
        $admins = User::where('role', 'admin')->get();
        if ($admins->isNotEmpty()) {
            Notification::send($admins, new NewOrderNotification($order));
        }
    }
}
