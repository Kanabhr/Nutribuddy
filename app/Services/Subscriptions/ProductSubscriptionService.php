<?php

namespace App\Services\Subscriptions;

use App\Jobs\SendLifecycleWhatsAppJob;
use App\Mail\ProductSubscriptionActivatedMail;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductCashfreeSubscriptionPlan;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionIntent;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use App\Services\Checkout\StateCityService;
use App\Services\Payments\CashfreeSubscriptionService;
use App\Services\PricingService;
use App\Services\ProductSubscriptionFulfillmentService;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Orchestrates product subscription AutoPay checkout, gateway sync, pause, resume, cancel, and renewal.
 */
class ProductSubscriptionService
{
    public function __construct(
        private readonly CashfreeSubscriptionService $cashfree,
        private readonly PricingService $pricingService,
        private readonly ProductSubscriptionFulfillmentService $fulfillmentService,
    ) {}

    /**
     * Resolves an active subscription plan and active product variant, enforcing product ownership when scoped.
     *
     * @return array{0: ProductSubscriptionPlan, 1: ProductVariant}
     */
    private function resolvePlanAndVariant(int $planId, int $variantId): array
    {
        $plan = ProductSubscriptionPlan::with(['product.taxRate', 'freeGiftVariant.product', 'freeGiftVariant.inventory'])
            ->where('is_active', true)
            ->findOrFail($planId);

        $variant = ProductVariant::with(['product.taxRate', 'product.images', 'inventory'])
            ->where('is_active', true)
            ->when($plan->product_id !== null, fn ($q) => $q->where('product_id', $plan->product_id))
            ->whereHas('product', fn ($q) => $q->where('is_active', true))
            ->findOrFail($variantId);

        return [$plan, $variant];
    }

    /**
     * Resolves an active plan for a variant when plan_id is omitted (e.g. storewide fallback or ?months=N).
     */
    public function resolveFallbackPlanIdForVariant(int $variantId, ?int $months = null): array
    {
        $variant = ProductVariant::with('product:id,slug,is_active')
            ->where('is_active', true)
            ->whereHas('product', fn ($q) => $q->where('is_active', true))
            ->findOrFail($variantId);

        $productPlans = ProductSubscriptionPlan::where('product_id', $variant->product_id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('duration_months')
            ->get();

        $pool = $productPlans->isNotEmpty()
            ? $productPlans
            : ProductSubscriptionPlan::whereNull('product_id')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('duration_months')
                ->get();

        $matched = ($months && $months > 0)
            ? ($pool->firstWhere('duration_months', $months) ?? $pool->first())
            : $pool->first();

        return [
            'variant' => $variant,
            'plan_id' => $matched?->id,
        ];
    }

    /**
     * Loads and validates plan, variant, stock, addresses, and GST breakdown for checkout display.
     *
     * @return array<string, mixed>
     */
    public function prepareCheckout(User $user, int $planId, int $variantId, ?int $preferredAddressId = null): array
    {
        [$plan, $variant] = $this->resolvePlanAndVariant($planId, $variantId);

        $addresses = $user->customerAddresses()->orderByDesc('is_default_shipping')->latest('id')->get();
        $selectedAddress = $preferredAddressId
            ? $addresses->firstWhere('id', $preferredAddressId)
            : $addresses->first();

        $shippingState = $selectedAddress?->state;
        $product = $variant->product;
        $month1Pricing = $this->pricingService->calculateSubscriptionCharge($product, (float) $plan->month_1_price, $shippingState, false);
        $recurringPricing = $this->pricingService->calculateSubscriptionCharge($product, (float) $plan->recurring_price, $shippingState, false);

        $calculation = $plan->calculateTotal((float) ($variant->display_compare_price ?: $variant->display_price));

        $available = app(StockService::class)->availableQuantityForProduct($product, $variant);
        $inStock = $available === null || $available >= 1;
        $states = app(StateCityService::class)->checkoutStates();

        return [
            'plan' => $plan,
            'variant' => $variant,
            'product' => $product,
            'user' => $user,
            'addresses' => $addresses,
            'selectedAddressId' => $selectedAddress?->id,
            'calculation' => $calculation,
            'month1Pricing' => $month1Pricing,
            'recurringPricing' => $recurringPricing,
            'storeState' => (string) Setting::get('store_state', 'Gujarat'),
            'states' => $states,
            'inStock' => $inStock,
        ];
    }

    /**
     * Initiates a Cashfree AutoPay subscription using a pre-auth `ProductSubscriptionIntent`.
     * No row is created in `product_subscriptions` or `customer_addresses` until Cashfree
     * confirms `ACTIVE` (or a non-AUTH cycle charge succeeds).
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function initiate(User $user, array $validated): array
    {
        [$plan, $variant] = $this->resolvePlanAndVariant(
            (int) $validated['plan_id'],
            (int) $validated['variant_id']
        );

        $product = $variant->product;

        [$intent, $shippingSnapshot, $month1Charge] = DB::transaction(function () use ($user, $plan, $variant, $product, $validated) {
            $stockService = app(StockService::class);
            if ($product->is_combo) {
                $available = $stockService->availableQuantityForProduct($product, $variant);
            } else {
                $available = $stockService->availableQuantityForSku((int) $product->id, (int) $variant->id, true);
            }

            if ($available !== null && $available < 1) {
                throw ValidationException::withMessages([
                    'variant_id' => ['Selected variant is currently out of stock for subscription.'],
                ]);
            }

            $billingSpec = $this->prepareScopedAddressSpec($user, $validated, 'billing', 'billing_address_id', true);
            $sameAsBilling = (bool) ($validated['shipping_same_as_billing'] ?? true);
            $shippingSpec = $sameAsBilling
                ? $billingSpec
                : $this->prepareScopedAddressSpec($user, $validated, 'shipping', 'address_id', false);

            $shippingSnapshot = $shippingSpec['snapshot'];
            $billingSnapshot = $billingSpec['snapshot'];
            $subRef = 'PSUB_'.strtoupper(Str::random(12));

            $month1Pricing = $this->pricingService->calculateSubscriptionCharge(
                $product,
                (float) $plan->month_1_price,
                (string) ($shippingSnapshot['state'] ?? ''),
                false
            );

            $suppliedEmail = trim((string) ($validated['customer_email'] ?? ''));

            $intent = ProductSubscriptionIntent::create([
                'uuid' => (string) Str::uuid(),
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'product_id' => $variant->product_id,
                'variant_id' => $variant->id,
                'address_id' => $shippingSpec['address_id'],
                'billing_address_id' => $billingSpec['address_id'],
                'cf_sub_reference' => $subRef,
                'cashfree_plan_id' => $plan->cashfree_plan_id ?: $plan->expectedCashfreePlanId($product),
                'status' => 'initiated',
                'month_1_price' => $plan->month_1_price,
                'recurring_price' => $plan->recurring_price,
                'payload_snapshot' => [
                    'shipping_address' => $shippingSnapshot,
                    'billing_address' => $billingSnapshot,
                    'billing_same_as_shipping' => $sameAsBilling && $billingSpec['address_id'] === $shippingSpec['address_id'] && empty($shippingSpec['create_payload']),
                    'new_billing_address' => $billingSpec['create_payload'],
                    'new_shipping_address' => ($sameAsBilling ? null : $shippingSpec['create_payload']),
                    'customer_gstin' => $validated['customer_gstin'] ?? null,
                    'customer_email' => $suppliedEmail !== '' ? $suppliedEmail : null,
                    'customer_name' => $billingSnapshot['name'] ?? ($shippingSnapshot['name'] ?? $user->name),
                ],
                'expires_at' => now()->addHours(2),
            ]);

            return [$intent, $shippingSnapshot, $month1Pricing];
        });

        // Reuse pre-stored Cashfree plan ID (custom product plan or per-product cached storewide default plan).
        if ($plan->product_id !== null) {
            if (empty($plan->cashfree_plan_id) || empty($plan->cashfree_plan_synced_at)) {
                $plan = $this->cashfree->syncProductPlan($plan, $product);
            }
            $cashfreePlanId = $plan->cashfree_plan_id ?: $plan->expectedCashfreePlanId($product);
        } else {
            $defaultMapping = ProductCashfreeSubscriptionPlan::where('product_id', $product->id)
                ->where('plan_id', $plan->id)
                ->first();

            if (! $defaultMapping || empty($defaultMapping->cashfree_plan_id) || empty($defaultMapping->cashfree_plan_synced_at)) {
                $defaultMapping = $this->cashfree->syncDefaultPlanForProduct($plan, $product);
            }
            $cashfreePlanId = $defaultMapping->cashfree_plan_id ?: $plan->expectedCashfreePlanId($product);
        }
        $intent->forceFill(['cashfree_plan_id' => $cashfreePlanId])->save();

        $subscriptionSessionId = null;
        $paymentSessionId = null;
        $authUrl = null;
        $allowSimulated = app()->environment('testing')
            && app()->runningUnitTests()
            && (! $this->cashfree->hasCredentials() || config('services.cashfree.env') === 'testing');

        if ($this->cashfree->hasCredentials() && config('services.cashfree.env') !== 'testing') {
            $customerPhone = $this->sanitizePhone((string) ($shippingSnapshot['phone'] ?: $user->phone ?: '9999999999'));
            $customerEmail = $user->email ?: trim((string) ($validated['customer_email'] ?? ''));

            $customerDetails = array_filter([
                'customer_id' => 'user_'.$user->id,
                'customer_name' => $shippingSnapshot['name'] ?: ($user->name ?: 'Customer'),
                'customer_email' => $customerEmail !== '' ? $customerEmail : null,
                'customer_phone' => $customerPhone,
            ], fn ($v) => $v !== null && $v !== '');

            // Normal AutoPay lifecycle: authorize mandate today (refundable Rs 1 auth), run all N cycles starting next month.
            $firstChargeAt = now('Asia/Kolkata')->addMonth()->format('Y-m-d\TH:i:sP');
            $cfPayload = [
                'subscription_id' => $intent->cf_sub_reference,
                'plan_details' => [
                    'plan_id' => $cashfreePlanId,
                ],
                'customer_details' => $customerDetails,
                'authorization_details' => [
                    'authorization_amount' => 1.00,
                    'authorization_amount_refund' => true,
                ],
                'subscription_first_charge_time' => $firstChargeAt,
                'subscription_meta' => [
                    'return_url' => route('subscribe.return').'?sub_ref='.$intent->cf_sub_reference,
                    'notify_url' => route('webhooks.cashfree.product-subscription'),
                    'notification_details' => [
                        'notification_modes' => $customerEmail !== '' ? ['EMAIL', 'SMS'] : ['SMS'],
                    ],
                ],
                'subscription_note' => mb_substr("{$product->name} ({$plan->duration_months} Months AutoPay)", 0, 120),
                'subscription_tags' => [
                    'user_id' => (string) $user->id,
                    'plan_id' => (string) $plan->id,
                    'variant_id' => (string) $variant->id,
                    'intent_uuid' => $intent->uuid,
                ],
            ];

            try {
                $cfResponse = $this->cashfree->createSubscription($cfPayload);
                $subscriptionSessionId = $cfResponse['subscription_session_id'] ?? $cfResponse['subs_session_id'] ?? null;
                $paymentSessionId = $cfResponse['payment_session_id'] ?? null;
                $authUrl = $cfResponse['authorisation_details']['authorization_url'] ?? ($cfResponse['auth_url'] ?? null);

                $intent->update([
                    'cashfree_subscription_id' => $cfResponse['subscription_id'] ?? $intent->cf_sub_reference,
                    'subscription_session_id' => $subscriptionSessionId,
                    'payment_session_id' => $paymentSessionId,
                    'auth_url' => $authUrl,
                    'gateway_status' => isset($cfResponse['subscription_status']) ? strtoupper((string) $cfResponse['subscription_status']) : 'INITIALIZED',
                ]);
            } catch (\Throwable $e) {
                if (! $allowSimulated) {
                    $intent->update([
                        'status' => 'failed',
                        'gateway_status' => 'FAILED',
                        'failure_reason' => mb_substr($e->getMessage(), 0, 500),
                    ]);
                    throw $e;
                }

                Log::warning('Local subscription gateway call fell back to simulation.', [
                    'intent_uuid' => $intent->uuid,
                    'message' => $e->getMessage(),
                ]);
            }
        } elseif (! $allowSimulated) {
            $intent->update([
                'status' => 'failed',
                'gateway_status' => 'CONFIG_ERROR',
                'failure_reason' => 'Subscription payment gateway credentials are not configured.',
            ]);
            throw new RuntimeException('Subscription payment gateway credentials are not configured.');
        }

        return [
            'status' => 'success',
            'intent_uuid' => $intent->uuid,
            'subscription_id' => null,
            'sub_ref' => $intent->cf_sub_reference,
            'cashfree_plan_id' => $cashfreePlanId,
            'mode' => $this->cashfree->environment(),
            'subscription_session_id' => $subscriptionSessionId,
            'payment_session_id' => $paymentSessionId,
            'auth_url' => $authUrl,
            'redirect_url' => (! $subscriptionSessionId && $authUrl)
                ? $authUrl
                : ($allowSimulated ? route('subscribe.return', ['sub_ref' => $intent->cf_sub_reference, 'simulated' => '1']) : null),
        ];
    }

    /**
     * Promotes a pre-auth `ProductSubscriptionIntent` into a canonical `ProductSubscription`
     * strictly after gateway authorization confirmation (`ACTIVE` / `COMPLETED` / real cycle capture).
     *
     * @param  array<string, mixed>  $gatewayData
     */
    public function finalizeAuthorizedIntent(
        ProductSubscriptionIntent $intent,
        string $cfStatus,
        array $gatewayData = []
    ): ProductSubscription {
        return DB::transaction(function () use ($intent, $cfStatus, $gatewayData): ProductSubscription {
            $lockedIntent = ProductSubscriptionIntent::query()
                ->whereKey($intent->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedIntent->product_subscription_id) {
                return ProductSubscription::query()
                    ->with(['product.taxRate', 'variant', 'plan', 'orders'])
                    ->findOrFail($lockedIntent->product_subscription_id);
            }

            $existingByRef = ProductSubscription::query()
                ->where('cf_sub_reference', $lockedIntent->cf_sub_reference)
                ->lockForUpdate()
                ->first();

            if ($existingByRef) {
                $lockedIntent->update([
                    'status' => 'completed',
                    'gateway_status' => $cfStatus,
                    'product_subscription_id' => $existingByRef->id,
                    'completed_at' => $lockedIntent->completed_at ?? now(),
                ]);

                return $existingByRef->load(['product.taxRate', 'variant', 'plan', 'orders']);
            }

            $user = User::query()->whereKey($lockedIntent->user_id)->lockForUpdate()->firstOrFail();
            $snapshot = is_array($lockedIntent->payload_snapshot) ? $lockedIntent->payload_snapshot : [];

            $billingAddressId = $lockedIntent->billing_address_id;
            if (! $billingAddressId && ! empty($snapshot['new_billing_address'])) {
                $billingAddr = $this->persistAddressPayload($user, $snapshot['new_billing_address'], true);
                $billingAddressId = $billingAddr->id;
            }

            $shippingAddressId = $lockedIntent->address_id;
            $sameAsBilling = (bool) ($snapshot['billing_same_as_shipping'] ?? true);
            if (! $shippingAddressId) {
                if (! empty($snapshot['new_shipping_address'])) {
                    $shippingAddr = $this->persistAddressPayload($user, $snapshot['new_shipping_address'], false);
                    $shippingAddressId = $shippingAddr->id;
                } elseif ($sameAsBilling && $billingAddressId) {
                    $shippingAddressId = $billingAddressId;
                }
            }

            $user->syncNameFromInput((string) ($snapshot['customer_name'] ?? ''));
            $suppliedEmail = trim((string) ($snapshot['customer_email'] ?? ''));
            if (! $user->email && $suppliedEmail !== '') {
                $exists = User::where('email', $suppliedEmail)->where('id', '!=', $user->id)->exists();
                if (! $exists) {
                    $user->forceFill(['email' => $suppliedEmail])->save();
                }
            }

            $mappedStatus = in_array(strtoupper($cfStatus), ['ACTIVE', 'COMPLETED'], true)
                ? strtoupper($cfStatus)
                : 'ACTIVE';

            $gatewaySubId = (string) ($gatewayData['subscription_id']
                ?? $lockedIntent->cashfree_subscription_id
                ?? $lockedIntent->cf_sub_reference);

            $subscription = ProductSubscription::create([
                'user_id' => $user->id,
                'plan_id' => $lockedIntent->plan_id,
                'product_id' => $lockedIntent->product_id,
                'variant_id' => $lockedIntent->variant_id,
                'address_id' => $shippingAddressId,
                'billing_address_id' => $billingAddressId,
                'shipping_address' => $snapshot['shipping_address'] ?? null,
                'billing_same_as_shipping' => $sameAsBilling,
                'billing_address' => $snapshot['billing_address'] ?? null,
                'customer_gstin' => $snapshot['customer_gstin'] ?? null,
                'cashfree_subscription_id' => $gatewaySubId,
                'cf_sub_reference' => $lockedIntent->cf_sub_reference,
                'cashfree_plan_id' => $lockedIntent->cashfree_plan_id,
                'subscription_session_id' => $lockedIntent->subscription_session_id,
                'auth_url' => $lockedIntent->auth_url,
                'status' => $mappedStatus,
                'cycles_completed' => 0,
                'max_cycles' => $lockedIntent->plan?->duration_months ?? 1,
                'month_1_price' => $lockedIntent->month_1_price,
                'recurring_price' => $lockedIntent->recurring_price,
                'next_billing_at' => $gatewayData['next_schedule_date'] ?? now()->addMonth(),
            ]);

            $lockedIntent->update([
                'status' => 'completed',
                'gateway_status' => $mappedStatus,
                'cashfree_subscription_id' => $gatewaySubId,
                'address_id' => $shippingAddressId,
                'billing_address_id' => $billingAddressId,
                'product_subscription_id' => $subscription->id,
                'completed_at' => now(),
            ]);

            $loadedSubscription = $subscription->load(['product.taxRate', 'variant', 'plan', 'orders', 'user']);

            $subIdForNotify = $loadedSubscription->id;
            DB::afterCommit(function () use ($subIdForNotify): void {
                $sub = ProductSubscription::with(['user', 'product', 'variant'])->find($subIdForNotify);
                if (! $sub) {
                    return;
                }

                if ($sub->user?->email) {
                    Mail::to($sub->user->email)->queue(new ProductSubscriptionActivatedMail($sub));
                }

                if ($sub->user?->phone) {
                    SendLifecycleWhatsAppJob::dispatch(
                        event: 'product_sub_activated',
                        entityType: 'product_subscription',
                        entityId: $sub->id,
                        phone: $sub->user->phone,
                        customerName: $sub->user->name,
                        values: [
                            'customer_name' => $sub->user->name ?: 'Customer',
                            'product_name' => $sub->product?->name ?? 'NutriBuddy Product',
                            'next_billing_date' => $sub->next_billing_at?->format('d M Y') ?: 'Next Month',
                            'billing_amount' => 'Rs. '.number_format((float) $sub->recurring_price, 2),
                        ],
                    );
                }
            });

            return $loadedSubscription;
        });
    }

    /**
     * Synchronizes a pre-auth `ProductSubscriptionIntent` against Cashfree Subscriptions API.
     * Promotes to `ProductSubscription` strictly on `ACTIVE` / `COMPLETED` (never on failure or pending).
     *
     * @return array{subscription: ?ProductSubscription, intent: ProductSubscriptionIntent, status: string, message: string, fulfilledOrder: ?Order}
     */
    public function syncIntentFromGateway(ProductSubscriptionIntent $intent): array
    {
        if ($intent->product_subscription_id) {
            $sub = $this->syncFromGateway($intent->productSubscription()->with(['product.taxRate', 'variant', 'plan', 'orders'])->firstOrFail());

            return [
                'subscription' => $sub,
                'intent' => $intent->fresh(),
                'status' => strtoupper((string) $sub->status),
                'message' => $sub->cycles_completed > 0
                    ? 'Your AutoPay mandate is active and your order has been confirmed.'
                    : 'Your AutoPay mandate is active! Your first cycle charge is scheduled for '.($sub->next_billing_at ? $sub->next_billing_at->format('M d, Y') : 'next month').'.',
                'fulfilledOrder' => $sub->orders()->where('subscription_cycle', 1)->first(),
            ];
        }

        $candidates = array_values(array_unique(array_filter([
            trim((string) $intent->cf_sub_reference),
            trim((string) $intent->cashfree_subscription_id),
        ], fn (string $v) => $v !== '')));

        if ($candidates === [] || ! $this->cashfree->hasCredentials()) {
            return [
                'subscription' => null,
                'intent' => $intent,
                'status' => strtoupper((string) $intent->status),
                'message' => 'Waiting for gateway confirmation.',
                'fulfilledOrder' => null,
            ];
        }

        $cfData = null;
        $gatewaySubId = $candidates[0];
        $lastException = null;

        foreach ($candidates as $candidateId) {
            try {
                $cfData = $this->cashfree->getSubscription($candidateId);
                $gatewaySubId = (string) ($cfData['subscription_id'] ?? $candidateId);
                break;
            } catch (\Throwable $e) {
                $lastException = $e;
                $msg = strtolower($e->getMessage());
                if (! str_contains($msg, 'does not exist') && ! str_contains($msg, 'not found')) {
                    throw $e;
                }
            }
        }

        if ($cfData === null) {
            throw $lastException ?? new RuntimeException('Failed to fetch subscription from Cashfree.');
        }

        $cfStatus = $this->mapGatewayStatus((string) ($cfData['subscription_status'] ?? ''));

        if (in_array($cfStatus, ['ACTIVE', 'COMPLETED'], true)) {
            $subscription = $this->finalizeAuthorizedIntent($intent, $cfStatus, [
                'subscription_id' => $gatewaySubId,
                'next_schedule_date' => $cfData['next_schedule_date'] ?? null,
            ]);
            $subscription = $this->syncSubscriptionPaymentsFromGateway($subscription, $gatewaySubId);

            return [
                'subscription' => $subscription,
                'intent' => $intent->fresh(),
                'status' => strtoupper((string) $subscription->status),
                'message' => 'Your AutoPay mandate is active and your order has been confirmed.',
                'fulfilledOrder' => $subscription->orders()->where('subscription_cycle', 1)->first(),
            ];
        }

        if ($cfStatus === 'BANK_APPROVAL_PENDING') {
            $intent->update([
                'status' => 'bank_approval_pending',
                'gateway_status' => 'BANK_APPROVAL_PENDING',
                'cashfree_subscription_id' => $gatewaySubId,
            ]);

            return [
                'subscription' => null,
                'intent' => $intent->fresh(),
                'status' => 'BANK_APPROVAL_PENDING',
                'message' => 'Your mandate is authorized and awaiting bank confirmation. Your subscription & tax invoice will be created automatically once your bank confirms.',
                'fulfilledOrder' => null,
            ];
        }

        if ($cfStatus === 'INITIALIZED') {
            $paymentsResponse = $this->cashfree->getSubscriptionPayments($gatewaySubId);
            $rawPayments = is_array($paymentsResponse)
                ? ($paymentsResponse['data'] ?? $paymentsResponse['payments'] ?? $paymentsResponse)
                : [];
            $failedAttempt = collect($rawPayments)->first(function ($p) {
                return is_array($p) && in_array(strtoupper((string) ($p['payment_status'] ?? $p['status'] ?? '')), ['FAILED', 'USER_DROPPED', 'CANCELLED'], true);
            });

            if ($failedAttempt || ($intent->expires_at && $intent->expires_at->isPast())) {
                $reason = is_array($failedAttempt)
                    ? (string) ($failedAttempt['failure_reason'] ?? $failedAttempt['payment_message'] ?? 'Authorization was cancelled or failed.')
                    : 'Subscription checkout expired before authorization.';
                $intent->update([
                    'status' => $failedAttempt ? 'failed' : 'expired',
                    'gateway_status' => is_array($failedAttempt) ? strtoupper((string) ($failedAttempt['payment_status'] ?? 'FAILED')) : 'EXPIRED',
                    'failure_reason' => mb_substr($reason, 0, 500),
                ]);

                return [
                    'subscription' => null,
                    'intent' => $intent->fresh(),
                    'status' => $failedAttempt ? 'FAILED' : 'EXPIRED',
                    'message' => 'Subscription mandate was not completed.',
                    'fulfilledOrder' => null,
                ];
            }

            return [
                'subscription' => null,
                'intent' => $intent->fresh(),
                'status' => 'INITIALIZED',
                'message' => 'Subscription authorization has not finished yet.',
                'fulfilledOrder' => null,
            ];
        }

        if (in_array($cfStatus, ['FAILED', 'CANCELLED', 'EXPIRED', 'ON_HOLD'], true)) {
            $localStatus = match ($cfStatus) {
                'CANCELLED' => 'cancelled',
                'EXPIRED' => 'expired',
                default => 'failed',
            };

            $intent->update([
                'status' => $localStatus,
                'gateway_status' => $cfStatus,
                'cashfree_subscription_id' => $gatewaySubId,
                'failure_reason' => $intent->failure_reason ?: "Gateway reported subscription {$cfStatus}.",
            ]);

            return [
                'subscription' => null,
                'intent' => $intent->fresh(),
                'status' => $cfStatus,
                'message' => 'Subscription mandate was not completed.',
                'fulfilledOrder' => null,
            ];
        }

        return [
            'subscription' => null,
            'intent' => $intent->fresh(),
            'status' => $cfStatus ?: strtoupper((string) $intent->status),
            'message' => 'Subscription authorization status updated.',
            'fulfilledOrder' => null,
        ];
    }

    /**
     * Verifies gateway subscription status after customer AutoPay authorization redirect.
     *
     * @return array{subscription: ?ProductSubscription, intent?: ?ProductSubscriptionIntent, status: string, message: string, fulfilledOrder: ?Order}
     */
    public function verifyReturn(User $user, string $subRef, bool $simulated = false): array
    {
        $subscription = ProductSubscription::with(['product.taxRate', 'variant', 'plan', 'orders'])
            ->where('cf_sub_reference', $subRef)
            ->where('user_id', $user->id)
            ->first();

        if ($subscription) {
            $fulfilledOrder = $subscription->orders()->where('subscription_cycle', 1)->first();
            if ($subscription->status === 'PENDING') {
                $subscription = $this->syncFromGateway($subscription);
                $fulfilledOrder = $subscription->orders()->where('subscription_cycle', 1)->first();
            }

            $message = match (strtoupper((string) $subscription->status)) {
                'ACTIVE', 'COMPLETED' => 'Your AutoPay mandate is active and your order has been confirmed.',
                'BANK_APPROVAL_PENDING', 'INITIALIZED' => 'Your mandate is authorized and awaiting bank confirmation. Your order & tax invoice will appear automatically once confirmed.',
                'CANCELLED', 'FAILED', 'EXPIRED' => 'Subscription mandate was not completed.',
                default => 'Subscription status updated.',
            };

            return [
                'subscription' => $subscription,
                'intent' => null,
                'status' => strtoupper((string) $subscription->status),
                'message' => $message,
                'fulfilledOrder' => $fulfilledOrder,
            ];
        }

        $intent = ProductSubscriptionIntent::with(['product.taxRate', 'variant', 'plan'])
            ->where('cf_sub_reference', $subRef)
            ->where('user_id', $user->id)
            ->first();

        if (! $intent) {
            return [
                'subscription' => null,
                'intent' => null,
                'status' => 'NOT_FOUND',
                'message' => 'Subscription not found.',
                'fulfilledOrder' => null,
            ];
        }

        if ($simulated && app()->environment('testing') && app()->runningUnitTests()) {
            $subscription = $this->finalizeAuthorizedIntent($intent, 'ACTIVE');
            $month1Charge = $this->pricingService->calculateSubscriptionCharge(
                $subscription->product,
                (float) $subscription->month_1_price,
                $subscription->shipping_address['state'] ?? null,
                false
            );

            $fulfilledOrder = $this->fulfillmentService->fulfillCycle(
                $subscription,
                1,
                (float) $month1Charge['grand_total'],
                'SIMULATED_TEST'
            );
            $subscription->refresh();

            return [
                'subscription' => $subscription,
                'intent' => $intent->fresh(),
                'status' => $subscription->status,
                'message' => 'Subscription activated and Cycle 1 order created.',
                'fulfilledOrder' => $fulfilledOrder,
            ];
        }

        return $this->syncIntentFromGateway($intent);
    }

    /**
     * Identifies Cashfree nominal/refundable mandate verification debits (e.g. Rs 1 AUTH checks)
     * so they are never treated as full Month 1 subscription cycle payments.
     */
    public function isTokenAuthorizationOnlyPayment(
        ProductSubscription $subscription,
        float $amount,
        ?string $paymentType = null,
        mixed $authAmountRefund = null
    ): bool {
        return $this->isTokenAuthorizationOnlyAmount(
            (float) ($subscription->month_1_price ?: $subscription->recurring_price ?: 0),
            (int) $subscription->cycles_completed,
            $amount,
            $paymentType,
            $authAmountRefund
        );
    }

    /**
     * Cashfree PG Subscriptions APIs (/pg/subscriptions/{subscription_id}*) expect the
     * merchant-defined `subscription_id` (`cf_sub_reference`, e.g. `PSUB_...`), whereas
     * older checkouts saved Cashfree's numeric `cf_subscription_id` in `cashfree_subscription_id`.
     *
     * @return list<string>
     */
    private function gatewaySubscriptionIdCandidates(ProductSubscription $subscription): array
    {
        $cfSubRef = trim((string) $subscription->cf_sub_reference);
        $storedId = trim((string) $subscription->cashfree_subscription_id);

        if ($storedId !== '' && ctype_digit($storedId) && $cfSubRef !== '') {
            return array_values(array_unique([$cfSubRef, $storedId]));
        }

        return array_values(array_unique(array_filter([$storedId, $cfSubRef], fn (string $v) => $v !== '')));
    }

    private function resolveGatewaySubscriptionId(ProductSubscription $subscription): ?string
    {
        return $this->gatewaySubscriptionIdCandidates($subscription)[0] ?? null;
    }

    /**
     * Synchronizes subscription state and any unfulfilled paid cycles from Cashfree.
     */
    public function syncFromGateway(ProductSubscription $subscription): ProductSubscription
    {
        $candidates = $this->gatewaySubscriptionIdCandidates($subscription);
        if ($candidates === [] || ! $this->cashfree->hasCredentials()) {
            return $subscription;
        }

        $cfData = null;
        $gatewaySubId = $candidates[0];
        $lastException = null;

        foreach ($candidates as $candidateId) {
            try {
                $cfData = $this->cashfree->getSubscription($candidateId);
                $gatewaySubId = (string) ($cfData['subscription_id'] ?? $candidateId);
                break;
            } catch (\Throwable $e) {
                $lastException = $e;
                $msg = strtolower($e->getMessage());
                if (! str_contains($msg, 'does not exist') && ! str_contains($msg, 'not found')) {
                    throw $e;
                }
            }
        }

        if ($cfData === null) {
            throw $lastException ?? new RuntimeException('Failed to fetch subscription from Cashfree.');
        }

        $cfStatus = $this->mapGatewayStatus((string) ($cfData['subscription_status'] ?? ''));

        $updates = [];
        if ($gatewaySubId !== '' && ($subscription->cashfree_subscription_id === null || ctype_digit((string) $subscription->cashfree_subscription_id))) {
            $updates['cashfree_subscription_id'] = $gatewaySubId;
        }
        if ($cfStatus !== '' && $cfStatus !== strtoupper((string) $subscription->status)) {
            $updates['status'] = $cfStatus;
        }
        if (! empty($cfData['next_schedule_date'])) {
            $updates['next_billing_at'] = $cfData['next_schedule_date'];
        }
        if (! empty($updates)) {
            $subscription->update($updates);
        }

        if (in_array($cfStatus, ['ACTIVE', 'COMPLETED'], true)) {
            $subscription = $this->syncSubscriptionPaymentsFromGateway($subscription, $gatewaySubId);
        }

        return $subscription->refresh();
    }

    /**
     * Fetches and fulfills any confirmed non-AUTH cycle payments for an active ProductSubscription.
     */
    public function syncSubscriptionPaymentsFromGateway(ProductSubscription $subscription, string $gatewaySubId): ProductSubscription
    {
        $paymentsResponse = $this->cashfree->getSubscriptionPayments($gatewaySubId);
        $rawPayments = is_array($paymentsResponse)
            ? ($paymentsResponse['data'] ?? $paymentsResponse['payments'] ?? $paymentsResponse)
            : [];
        $payments = collect($rawPayments)
            ->filter(fn ($p) => is_array($p) && strtoupper((string) ($p['payment_status'] ?? $p['status'] ?? '')) === 'SUCCESS')
            ->sortBy(fn ($p) => (int) ($p['cycle'] ?? $p['payment_cycle'] ?? 1))
            ->values();

        foreach ($payments as $index => $paidPayment) {
            $cfPaymentId = (string) ($paidPayment['cf_payment_id'] ?? $paidPayment['payment_id'] ?? ('CF_SUB_'.($index + 1)));
            $defaultGross = $this->pricingService->calculateSubscriptionCharge(
                $subscription->product,
                ((int) $subscription->cycles_completed === 0 && $index === 0)
                    ? (float) $subscription->month_1_price
                    : (float) $subscription->recurring_price,
                $subscription->shipping_address['state'] ?? null,
                false
            )['grand_total'];
            $amount = (float) ($paidPayment['payment_amount'] ?? $paidPayment['amount'] ?? $defaultGross);
            $paymentType = isset($paidPayment['payment_type']) ? (string) $paidPayment['payment_type'] : null;
            $authAmountRefund = data_get($paidPayment, 'authorization_details.authorization_amount_refund');

            if ($this->isTokenAuthorizationOnlyPayment($subscription, $amount, $paymentType, $authAmountRefund)
                || $this->isTokenAuthorizationOnlyAmount((float) $subscription->month_1_price, (int) $subscription->cycles_completed, $amount, $paymentType, $authAmountRefund)) {
                Log::warning('Skipped Cashfree Rs 1/refundable token authorization payment during subscription sync.', [
                    'subscription_id' => $subscription->id,
                    'cf_sub_reference' => $subscription->cf_sub_reference,
                    'cf_payment_id' => $cfPaymentId,
                    'payment_type' => $paymentType,
                    'amount' => $amount,
                    'expected_month_1' => (float) $subscription->month_1_price,
                ]);

                continue;
            }

            $alreadyFulfilledThisPayment = Payment::query()
                ->where('gateway_payment_id', $cfPaymentId)
                ->whereHas('order', fn ($q) => $q->where('product_subscription_id', $subscription->id))
                ->exists();
            if ($alreadyFulfilledThisPayment) {
                continue;
            }

            $cycle = (int) ($paidPayment['cycle'] ?? $paidPayment['payment_cycle'] ?? ($index + 1));
            $cycleTaken = Order::query()
                ->where('product_subscription_id', $subscription->id)
                ->where('subscription_cycle', $cycle)
                ->exists();
            if ($cycleTaken) {
                $cycle = ((int) Order::query()
                    ->where('product_subscription_id', $subscription->id)
                    ->max('subscription_cycle')) + 1;
            }

            if ($cycle > (int) $subscription->max_cycles) {
                continue;
            }

            $this->fulfillmentService->fulfillCycle($subscription, $cycle, $amount, $cfPaymentId);
            $subscription->refresh();
        }

        return $subscription->refresh();
    }

    /**
     * Checks raw amounts before a `ProductSubscription` model is hydrated (used for intent webhook guards).
     */
    public function isTokenAuthorizationOnlyAmount(
        float $expectedMonth1,
        int $cyclesCompleted,
        float $amount,
        ?string $paymentType = null,
        mixed $authAmountRefund = null
    ): bool {
        if ($authAmountRefund === true || $authAmountRefund === 1 || $authAmountRefund === 'true' || $authAmountRefund === '1') {
            return true;
        }

        // Zero-amount mandate authorization records must NEVER create a Rs 0.00 order on paid plans.
        if ($amount <= 0) {
            return $expectedMonth1 > 0;
        }

        if ($expectedMonth1 < 20.0) {
            return false;
        }

        $normalizedType = strtoupper(trim((string) $paymentType));
        $isAuthOrInitial = $normalizedType === 'AUTH' || ($cyclesCompleted === 0 && $normalizedType === '');

        return $isAuthOrInitial && $amount < round($expectedMonth1 * 0.5, 2);
    }

    public function pause(User $user, ProductSubscription $subscription, ?string $reason = null): ProductSubscription
    {
        abort_unless((int) $subscription->user_id === (int) $user->id, 403);
        if (! $subscription->canPause()) {
            throw new RuntimeException('Only active subscriptions with remaining cycles can be paused.');
        }

        $gatewaySubId = $this->resolveGatewaySubscriptionId($subscription);
        if ($gatewaySubId && $this->cashfree->hasCredentials() && config('services.cashfree.env') !== 'testing') {
            $this->cashfree->manageSubscription($gatewaySubId, 'PAUSE');
        }

        $subscription->update([
            'status' => 'PAUSED',
            'paused_at' => now(),
            'pause_reason' => $reason ? trim($reason) : null,
        ]);

        return $subscription->refresh();
    }

    public function resume(User $user, ProductSubscription $subscription): ProductSubscription
    {
        abort_unless((int) $subscription->user_id === (int) $user->id, 403);
        if (! $subscription->canResume()) {
            throw new RuntimeException('Only paused subscriptions with remaining cycles can be resumed.');
        }

        $gatewaySubId = $this->resolveGatewaySubscriptionId($subscription);
        if ($gatewaySubId && $this->cashfree->hasCredentials() && config('services.cashfree.env') !== 'testing') {
            $this->cashfree->manageSubscription($gatewaySubId, 'ACTIVATE');
        }

        $nextBilling = $subscription->next_billing_at && $subscription->next_billing_at->isFuture()
            ? $subscription->next_billing_at
            : now()->addMonth();

        $subscription->update([
            'status' => 'ACTIVE',
            'resumed_at' => now(),
            'next_billing_at' => $nextBilling,
        ]);

        return $subscription->refresh();
    }

    public function cancel(User $user, ProductSubscription $subscription, ?string $reason = null): ProductSubscription
    {
        abort_unless((int) $subscription->user_id === (int) $user->id, 403);
        if (! $subscription->canCancel()) {
            throw new RuntimeException('This subscription cannot be cancelled in its current state.');
        }

        $gatewaySubId = $this->resolveGatewaySubscriptionId($subscription);
        if ($gatewaySubId && $this->cashfree->hasCredentials() && config('services.cashfree.env') !== 'testing') {
            $this->cashfree->manageSubscription($gatewaySubId, 'CANCEL');
        }

        $subscription->update([
            'status' => 'CANCELLED',
            'cancelled_at' => now(),
            'next_billing_at' => null,
            'cancellation_reason' => $reason ? trim($reason) : null,
        ]);

        return $subscription->refresh();
    }

    /** @return array{plan_id: int, variant_id: int, address_id: ?int} */
    public function prepareRenewParams(User $user, ProductSubscription $subscription): array
    {
        abort_unless((int) $subscription->user_id === (int) $user->id, 403);
        if (! $subscription->canRenew()) {
            throw new RuntimeException('Active or paused subscriptions can be resumed directly instead of renewed.');
        }

        return [
            'plan_id' => (int) $subscription->plan_id,
            'variant_id' => (int) $subscription->variant_id,
            'address_id' => $subscription->address_id ? (int) $subscription->address_id : null,
        ];
    }

    public function mapGatewayStatus(string $status): string
    {
        return match (strtoupper(str_replace(' ', '_', trim($status)))) {
            'CUSTOMER_PAUSED' => 'PAUSED',
            'CUSTOMER_CANCELLED', 'TERMINATED' => 'CANCELLED',
            default => strtoupper(str_replace(' ', '_', trim($status))),
        };
    }

    /**
     * Validates an existing scoped CustomerAddress OR prepares creation payload for deferred persistence
     * until payment authorization succeeds.
     *
     * @param  array<string, mixed>  $validated
     * @return array{address_id: ?int, snapshot: array<string, mixed>, create_payload: ?array<string, mixed>}
     */
    private function prepareScopedAddressSpec(
        User $user,
        array $validated,
        string $prefix,
        string $idKey,
        bool $isBilling
    ): array {
        if (! empty($validated[$idKey])) {
            $addr = CustomerAddress::where('user_id', $user->id)
                ->findOrFail((int) $validated[$idKey]);

            return [
                'address_id' => $addr->id,
                'snapshot' => [
                    'name' => $addr->full_name ?: $user->name,
                    'phone' => $addr->phone ?: $user->phone,
                    'address_line_1' => $addr->address_line_1,
                    'address_line_2' => $addr->address_line_2,
                    'city' => $addr->city,
                    'state' => $addr->state,
                    'postal_code' => $addr->postal_code,
                    'country' => $addr->country ?? 'India',
                ],
                'create_payload' => null,
            ];
        }

        $payload = [
            'full_name' => $validated[$prefix.'_name'],
            'phone' => $validated[$prefix.'_phone'],
            'address_line_1' => $validated[$prefix.'_address_line_1'],
            'address_line_2' => $validated[$prefix.'_address_line_2'] ?? null,
            'city' => $validated[$prefix.'_city'],
            'state' => $validated[$prefix.'_state'],
            'postal_code' => $validated[$prefix.'_postal_code'],
            'country' => 'India',
            'is_billing' => $isBilling,
        ];

        return [
            'address_id' => null,
            'snapshot' => [
                'name' => $payload['full_name'] ?: $user->name,
                'phone' => $payload['phone'] ?: $user->phone,
                'address_line_1' => $payload['address_line_1'],
                'address_line_2' => $payload['address_line_2'],
                'city' => $payload['city'],
                'state' => $payload['state'],
                'postal_code' => $payload['postal_code'],
                'country' => 'India',
            ],
            'create_payload' => $payload,
        ];
    }

    /**
     * Persists a deferred address payload only when the subscription intent is authorized.
     *
     * @param  array<string, mixed>  $payload
     */
    private function persistAddressPayload(User $user, array $payload, bool $isBilling): CustomerAddress
    {
        $hasAnyExisting = $user->customerAddresses()->exists();

        return CustomerAddress::create([
            'user_id' => $user->id,
            'full_name' => $payload['full_name'],
            'phone' => $payload['phone'],
            'address_line_1' => $payload['address_line_1'],
            'address_line_2' => $payload['address_line_2'] ?? null,
            'city' => $payload['city'],
            'state' => $payload['state'],
            'postal_code' => $payload['postal_code'],
            'country' => $payload['country'] ?? 'India',
            'is_default_shipping' => ! $isBilling && ! $hasAnyExisting,
            'is_default_billing' => $isBilling && ! $hasAnyExisting,
        ]);
    }

    private function sanitizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: '';
        if (strlen($digits) >= 10) {
            return substr($digits, -10);
        }

        return '9999999999';
    }
}
