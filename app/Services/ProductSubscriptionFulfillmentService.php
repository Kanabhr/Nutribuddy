<?php

namespace App\Services;

use App\Mail\OrderPlacedAdminMail;
use App\Mail\OrderPlacedCustomerMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductSubscription;
use App\Models\ProductVariant;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Services\Ecommerce\InvoiceNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class ProductSubscriptionFulfillmentService
{
    public function __construct(
        protected StockService $stockService,
        protected InvoiceNumberService $invoiceNumberService,
        protected ?PricingService $pricingService = null,
    ) {}

    /**
     * Fulfill a cycle of a product subscription by creating an Order and OrderItems.
     */
    public function fulfillCycle(
        ProductSubscription $subscription,
        int $cycleNumber,
        float $chargedAmount,
        ?string $transactionId = null
    ): ?Order {
        return DB::transaction(function () use ($subscription, $cycleNumber, $chargedAmount, $transactionId) {
            $lockedSubscription = ProductSubscription::query()
                ->whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Idempotency: check inside the transaction lock if an order already exists for this subscription and cycle.
            $existingOrder = Order::where('product_subscription_id', $lockedSubscription->id)
                ->where(function ($query) use ($cycleNumber) {
                    $query->where('subscription_cycle', $cycleNumber)
                        ->orWhere('admin_note', 'like', "%Cycle #{$cycleNumber} %");
                })
                ->first();

            if ($existingOrder) {
                Log::info("Subscription #{$lockedSubscription->id} Cycle #{$cycleNumber} already fulfilled as Order #{$existingOrder->id}");

                return $existingOrder;
            }

            if ($chargedAmount <= 0 && (float) ($lockedSubscription->month_1_price ?: $lockedSubscription->recurring_price ?: 0) > 0) {
                throw new \InvalidArgumentException("Cannot fulfill paid subscription #{$lockedSubscription->id} Cycle #{$cycleNumber} with zero payment amount.");
            }

            $user = $lockedSubscription->user;
            $variant = $lockedSubscription->variant ?: ProductVariant::with('product.taxRate')->find($lockedSubscription->variant_id);
            $product = $lockedSubscription->product ?: $variant->product;
            $plan = $lockedSubscription->plan;

            $cycleDemands = [[
                'product_id' => (int) $product->id,
                'variant_id' => $variant?->id ? (int) $variant->id : null,
                'quantity' => 1,
                'label' => $product->name,
            ]];
            if ($cycleNumber === 1 && $plan && $plan->free_gift_variant_id) {
                $giftVariantCheck = ProductVariant::with('product')->find($plan->free_gift_variant_id);
                if ($giftVariantCheck) {
                    $cycleDemands[] = [
                        'product_id' => (int) $giftVariantCheck->product_id,
                        'variant_id' => (int) $giftVariantCheck->id,
                        'quantity' => 1,
                        'label' => $giftVariantCheck->product?->name ?? 'Subscription Gift',
                    ];
                }
            }
            $this->stockService->assertLineDemandsAvailable($cycleDemands, true);
            $address = $lockedSubscription->shipping_address ?: [];
            $billingAddress = $lockedSubscription->billing_address ?: $address;
            $pricing = ($this->pricingService ?? app(PricingService::class))
                ->calculateSubscriptionCharge($product, $chargedAmount, $address['state'] ?? null, true);

            $orderNumber = 'ORD-SUB-' . strtoupper(Str::random(8));
            $invoiceNumber = $this->invoiceNumberService->generateNextInvoiceNumber();

            $order = Order::create([
                'order_number' => $orderNumber,
                'invoice_number' => $invoiceNumber,
                'checkout_token' => 'SUB_' . Str::random(24),
                'user_id' => $user->id,
                'product_subscription_id' => $lockedSubscription->id,
                'subscription_cycle' => $cycleNumber,
                'status' => 'processing',
                'fulfillment_status' => 'unfulfilled',
                'payment_status' => 'paid',
                'payment_method' => 'cashfree_subscription',
                'currency' => 'INR',
                'customer_name' => $billingAddress['name'] ?? ($address['name'] ?? $user->name),
                'customer_email' => $user->email,
                'customer_phone' => $billingAddress['phone'] ?? ($address['phone'] ?? $user->phone),
                'customer_gstin' => $lockedSubscription->customer_gstin,
                'shipping_name' => $address['name'] ?? $user->name,
                'shipping_phone' => $address['phone'] ?? $user->phone,
                'shipping_address_line_1' => $address['address_line_1'] ?? 'Address line 1',
                'shipping_address_line_2' => $address['address_line_2'] ?? null,
                'shipping_city' => $address['city'] ?? 'City',
                'shipping_state' => $address['state'] ?? 'State',
                'shipping_postal_code' => $address['postal_code'] ?? '000000',
                'shipping_country' => $address['country'] ?? 'India',
                'billing_address_id' => $lockedSubscription->billing_address_id ?: $lockedSubscription->address_id,
                'billing_same_as_shipping' => (bool) ($lockedSubscription->billing_same_as_shipping ?? true),
                'billing_name' => $billingAddress['name'] ?? ($address['name'] ?? $user->name),
                'billing_phone' => $billingAddress['phone'] ?? ($address['phone'] ?? $user->phone),
                'billing_address_line_1' => $billingAddress['address_line_1'] ?? ($address['address_line_1'] ?? 'Address line 1'),
                'billing_address_line_2' => $billingAddress['address_line_2'] ?? ($address['address_line_2'] ?? null),
                'billing_city' => $billingAddress['city'] ?? ($address['city'] ?? 'City'),
                'billing_state' => $billingAddress['state'] ?? ($address['state'] ?? 'State'),
                'billing_postal_code' => $billingAddress['postal_code'] ?? ($address['postal_code'] ?? '000000'),
                'billing_country' => $billingAddress['country'] ?? ($address['country'] ?? 'India'),
                'subtotal' => $pricing['subtotal'],
                'tax_total' => $pricing['tax_amount'],
                'gst_total' => $pricing['tax_amount'],
                'cgst_total' => $pricing['cgst_total'],
                'sgst_total' => $pricing['sgst_total'],
                'igst_total' => $pricing['igst_total'],
                'discount_total' => 0.00,
                'shipping_total' => 0.00,
                'grand_total' => $pricing['grand_total'],
                'placed_at' => now(),
                'admin_note' => "Auto-generated from Subscription #{$lockedSubscription->id} (Cycle #{$cycleNumber} of {$lockedSubscription->max_cycles}). Transaction: " . ($transactionId ?: 'N/A'),
            ]);

            // 1. Primary Line Item (OrderItemObserver::created deducts stock once automatically)
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'product_name' => $variant ? "{$product->name} - {$variant->name}" : $product->name,
                'sku' => $variant->sku ?: ($product->sku ?: 'SKU-' . $variant->id),
                'quantity' => 1,
                'unit_price' => $pricing['subtotal'],
                'tax_percent' => $pricing['tax_percent'],
                'tax_code' => $pricing['tax_code'],
                'tax_amount' => $pricing['tax_amount'],
                'gst_amount' => $pricing['tax_amount'],
                'discount_amount' => 0.00,
                'line_total' => $pricing['subtotal'],
                'item_snapshot' => [
                    'product_slug' => $product->slug,
                    'variant_name' => $variant->name,
                    'hsn_code' => $pricing['hsn_code'],
                    'subscription_cycle' => $cycleNumber,
                    'max_cycles' => $lockedSubscription->max_cycles,
                ],
            ]);

            // 2. Free Gift Line Item (Cycle 1 perk if configured; OrderItemObserver::created deducts stock)
            if ($cycleNumber === 1 && $plan && $plan->free_gift_variant_id) {
                $giftVariant = ProductVariant::with('product')->find($plan->free_gift_variant_id);
                if ($giftVariant) {
                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $giftVariant->product_id,
                        'product_variant_id' => $giftVariant->id,
                        'product_name' => $giftVariant->product->name . ' (Free Subscription Gift) - ' . $giftVariant->name,
                        'sku' => $giftVariant->sku ?: 'GIFT-' . $giftVariant->id,
                        'quantity' => 1,
                        'unit_price' => 0.00,
                        'tax_percent' => 0.00,
                        'tax_amount' => 0.00,
                        'gst_amount' => 0.00,
                        'discount_amount' => 0.00,
                        'line_total' => 0.00,
                        'item_snapshot' => [
                            'product_slug' => $giftVariant->product?->slug,
                            'variant_name' => $giftVariant->name,
                            'is_free_gift' => true,
                            'hsn_code' => $giftVariant->product?->hsn_code ?: '210690',
                            'subscription_cycle' => $cycleNumber,
                        ],
                    ]);
                }
            }

            Payment::create([
                'order_id' => $order->id,
                'provider' => 'cashfree_subscription',
                'transaction_type' => 'capture',
                'status' => 'success',
                'currency' => 'INR',
                'amount' => $pricing['grand_total'],
                'gateway_order_id' => $lockedSubscription->cashfree_subscription_id ?: $lockedSubscription->cf_sub_reference,
                'gateway_payment_id' => $transactionId ?: ('CF_SUB_CYCLE_' . $cycleNumber),
                'paid_at' => now(),
                'notes' => "Cashfree AutoPay Cycle #{$cycleNumber} of {$lockedSubscription->max_cycles}",
            ]);

            // Update Subscription Cycle Status
            $newCycleCount = max($lockedSubscription->cycles_completed, $cycleNumber);
            $isComplete = $newCycleCount >= $lockedSubscription->max_cycles;

            $lockedSubscription->update([
                'status' => $isComplete ? 'COMPLETED' : 'ACTIVE',
                'cycles_completed' => $newCycleCount,
                'last_billed_at' => now(),
                'next_billing_at' => $isComplete ? null : now()->addMonth(),
                'last_payment_status' => 'SUCCESS',
                'last_payment_id' => $transactionId,
                'last_payment_failure_reason' => null,
            ]);

            // Send Confirmation Email & Admin Notification
            try {
                $order->loadMissing('items.productVariant');
                if ($user->email) {
                    Mail::to($user->email)->queue(new OrderPlacedCustomerMail($order));
                }
                $admins = User::where('role', 'admin')->where('is_active', true)->get();
                if ($admins->isNotEmpty()) {
                    Notification::send($admins, new NewOrderNotification($order));
                    foreach ($admins->pluck('email')->filter()->unique() as $adminEmail) {
                        Mail::to($adminEmail)->queue(new OrderPlacedAdminMail($order));
                    }
                }
            } catch (\Throwable $mailErr) {
                Log::warning("Subscription Order #{$order->id} notification warning: " . $mailErr->getMessage());
            }

            Log::info("Subscription #{$lockedSubscription->id} successfully fulfilled Cycle #{$cycleNumber} as Order #{$order->id}");

            if ($isComplete
                && (int) $lockedSubscription->max_cycles > 1
                && filled($lockedSubscription->cashfree_subscription_id)
                && ! str_starts_with((string) $transactionId, 'SIMULATED')) {
                $gatewaySubId = (string) ($lockedSubscription->cf_sub_reference ?: $lockedSubscription->cashfree_subscription_id);
                $subIdForLog = $lockedSubscription->id;
                DB::afterCommit(function () use ($gatewaySubId, $subIdForLog): void {
                    try {
                        $cfSub = app(\App\Services\Payments\CashfreeSubscriptionService::class);
                        if ($cfSub->hasCredentials() && config('services.cashfree.env') !== 'testing') {
                            $cfSub->manageSubscription($gatewaySubId, 'CANCEL');
                        }
                    } catch (\Throwable $cancelErr) {
                        Log::warning('Non-blocking AutoPay cancellation after final cycle completion failed.', [
                            'subscription_id' => $subIdForLog,
                            'gateway_sub_id' => $gatewaySubId,
                            'message' => $cancelErr->getMessage(),
                        ]);
                    }
                });
            }

            return $order;
        });
    }
}
