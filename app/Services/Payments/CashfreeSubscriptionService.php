<?php

namespace App\Services\Payments;

use App\Models\DietSubscription;
use App\Models\Product;
use App\Models\ProductCashfreeSubscriptionPlan;
use App\Models\ProductSubscriptionPlan;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class CashfreeSubscriptionService
{
    protected string $appId;

    protected string $secretKey;

    protected string $apiVersion;

    protected string $env;

    protected ?string $lastPlanSyncError = null;

    public function __construct()
    {
        $this->appId = (string) (config('services.cashfree.subscription_app_id') ?: config('services.cashfree.app_id'));
        $this->secretKey = (string) (config('services.cashfree.subscription_secret_key') ?: config('services.cashfree.secret_key'));
        $this->apiVersion = (string) config('services.cashfree.api_version', '2025-01-01');
        $this->env = (string) config('services.cashfree.env', 'sandbox');
    }

    public function hasCredentials(): bool
    {
        return $this->appId !== '' && $this->secretKey !== '';
    }

    public function environment(): string
    {
        return $this->env === 'production' ? 'production' : 'sandbox';
    }

    public function baseUrl(): string
    {
        return $this->env === 'production'
            ? 'https://api.cashfree.com/pg'
            : 'https://sandbox.cashfree.com/pg';
    }

    public function client(): PendingRequest
    {
        return Http::acceptJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->withOptions(['verify' => ! app()->environment(['local', 'testing'])])
            ->withHeaders([
                'x-client-id' => $this->appId,
                'x-client-secret' => $this->secretKey,
                'x-api-version' => $this->apiVersion,
                'Content-Type' => 'application/json',
            ]);
    }

    public function lastPlanSyncError(): ?string
    {
        return $this->lastPlanSyncError;
    }

    /**
     * Checks whether a remote Cashfree PG Plan still matches expected recurring amount, cap, and cycles.
     * Cashfree plans are immutable once created, so any drift requires registering a new versioned plan_id.
     */
    public function gatewayPlanMatchesPayload(array $cfPlan, array $expectedPayload): bool
    {
        $remoteRecurring = round((float) ($cfPlan['plan_recurring_amount'] ?? -1), 2);
        $expectedRecurring = round((float) ($expectedPayload['plan_recurring_amount'] ?? 0), 2);
        $remoteMax = round((float) ($cfPlan['plan_max_amount'] ?? -1), 2);
        $expectedMax = round((float) ($expectedPayload['plan_max_amount'] ?? 0), 2);
        $remoteCycles = (int) ($cfPlan['plan_max_cycles'] ?? -1);
        $expectedCycles = (int) ($expectedPayload['plan_max_cycles'] ?? 0);

        return abs($remoteRecurring - $expectedRecurring) < 0.01
            && abs($remoteMax - $expectedMax) < 0.01
            && ($expectedCycles <= 0 || $remoteCycles <= 0 || $remoteCycles === $expectedCycles);
    }

    /**
     * Ensures a plan exists on Cashfree (fetch first or create), handling race conflicts idempotently.
     */
    public function ensurePlan(array $planPayload): array
    {
        $planId = (string) ($planPayload['plan_id'] ?? '');
        if ($planId === '') {
            throw new RuntimeException('Cashfree plan_id is required.');
        }

        try {
            $existing = $this->getPlan($planId, logError: false);
        } catch (\Throwable) {
            $existing = null;
        }

        if (is_array($existing)) {
            if ($this->gatewayPlanMatchesPayload($existing, $planPayload)) {
                return $existing;
            }

            throw new RuntimeException("Existing Cashfree plan [{$planId}] pricing differs from payload.");
        }

        try {
            return $this->createPlan($planPayload);
        } catch (\Throwable $createException) {
            // Retry GET once in case concurrent save registered the matching plan_id first.
            try {
                $existing = $this->getPlan($planId, logError: false);
                if ($this->gatewayPlanMatchesPayload($existing, $planPayload)) {
                    return $existing;
                }
            } catch (\Throwable) {
            }

            throw $createException;
        }
    }

    /**
     * Syncs all active custom plans (or storewide defaults when no custom plans exist) for one product.
     *
     * @return array{synced: int, failed: int, errors: array<int, string>}
     */
    public function syncAllPlansForProduct(Product $product, bool $verifyExisting = false): array
    {
        $synced = 0;
        $failed = 0;
        $errors = [];

        $product->loadMissing('taxRate');
        $customPlans = $product->subscriptionPlans()->where('is_active', true)->orderBy('sort_order')->get();

        if ($customPlans->isNotEmpty()) {
            foreach ($customPlans as $plan) {
                if (! $verifyExisting && ! empty($plan->cashfree_plan_id) && $plan->cashfree_plan_synced_at !== null) {
                    $synced++;

                    continue;
                }

                $updated = $this->syncProductPlan($plan, $product, $verifyExisting);
                if ($updated->cashfree_plan_synced_at) {
                    $synced++;
                } else {
                    $failed++;
                    if ($this->lastPlanSyncError) {
                        $errors[] = "{$updated->duration_months}M: {$this->lastPlanSyncError}";
                    }
                }
            }

            return compact('synced', 'failed', 'errors');
        }

        $defaultPlans = ProductSubscriptionPlan::whereNull('product_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('duration_months')
            ->get();

        foreach ($defaultPlans as $defaultPlan) {
            $mapping = $this->syncDefaultPlanForProduct($defaultPlan, $product, false, $verifyExisting);
            if ($mapping->cashfree_plan_synced_at) {
                $synced++;
            } else {
                $failed++;
                if ($this->lastPlanSyncError) {
                    $errors[] = "{$defaultPlan->duration_months}M: {$this->lastPlanSyncError}";
                }
            }
        }

        return compact('synced', 'failed', 'errors');
    }

    /**
     * Ensures the local ProductCashfreeSubscriptionPlan mapping row & version exist without network calls.
     */
    public function prepareDefaultPlanMapping(
        ProductSubscriptionPlan $defaultPlan,
        Product $product,
        bool $bumpVersion = false
    ): ProductCashfreeSubscriptionPlan {
        $mapping = ProductCashfreeSubscriptionPlan::firstOrNew([
            'product_id' => $product->id,
            'plan_id' => $defaultPlan->id,
        ]);

        $previousVersion = (int) ($mapping->exists ? $mapping->cashfree_plan_version : 0);
        $version = max(1, $previousVersion, (int) ($defaultPlan->cashfree_plan_version ?: 1));
        if ($mapping->exists && ($bumpVersion || $version > $previousVersion)) {
            if ($bumpVersion) {
                $version++;
            }
            $mapping->cashfree_plan_synced_at = null;
        }

        $mapping->cashfree_plan_version = $version;
        $mapping->cashfree_plan_id = $defaultPlan->expectedCashfreePlanId($product, $version);
        $mapping->save();

        return $mapping;
    }

    /**
     * Pre-registers (or bumps version if Cashfree has drifted pricing) a product-scoped ProductSubscriptionPlan.
     */
    public function syncProductPlan(ProductSubscriptionPlan $plan, ?Product $product = null, bool $forceVerify = false): ProductSubscriptionPlan
    {
        $product = $product ?: $plan->product()->with('taxRate')->first();
        if (! $product) {
            return $plan;
        }

        if ($plan->product_id === null) {
            $this->syncDefaultPlanForProduct($plan, $product, false, $forceVerify);

            return $plan;
        }

        $product->loadMissing('taxRate');
        $version = max(1, (int) ($plan->cashfree_plan_version ?: 1));
        $planId = $plan->cashfree_plan_id ?: $plan->expectedCashfreePlanId($product, $version);

        if ($plan->cashfree_plan_id !== $planId) {
            $plan->forceFill(['cashfree_plan_id' => $planId])->save();
        }

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $payload = $plan->buildCashfreePlanPayload($product, null, $planId);
            if ($this->registerPlanOnGateway($plan, $product, $planId, $payload)) {
                $plan->forceFill([
                    'cashfree_plan_version' => $version,
                    'cashfree_plan_id' => $planId,
                    'cashfree_plan_synced_at' => now(),
                ])->save();

                return $plan->refresh();
            }

            if ($this->lastPlanSyncError && str_contains($this->lastPlanSyncError, 'pricing differs')) {
                $version++;
                $planId = $plan->expectedCashfreePlanId($product, $version);
                $plan->forceFill([
                    'cashfree_plan_version' => $version,
                    'cashfree_plan_id' => $planId,
                    'cashfree_plan_synced_at' => null,
                ])->save();
                continue;
            }

            break;
        }

        return $plan->refresh();
    }

    /**
     * Pre-registers and stores the per-product Cashfree plan ID for a storewide default plan (product_id = null).
     */
    public function syncDefaultPlanForProduct(
        ProductSubscriptionPlan $defaultPlan,
        Product $product,
        bool $bumpVersion = false,
        bool $forceVerify = false
    ): ProductCashfreeSubscriptionPlan {
        $product->loadMissing('taxRate');

        $mapping = ProductCashfreeSubscriptionPlan::firstOrNew([
            'product_id' => $product->id,
            'plan_id' => $defaultPlan->id,
        ]);

        $previousVersion = (int) ($mapping->exists ? $mapping->cashfree_plan_version : 0);
        $version = max(1, $previousVersion, (int) ($defaultPlan->cashfree_plan_version ?: 1));
        if ($mapping->exists && ($bumpVersion || $version > $previousVersion)) {
            if ($bumpVersion) {
                $version++;
            }
            $mapping->cashfree_plan_synced_at = null;
        }

        $planId = $defaultPlan->expectedCashfreePlanId($product, $version);
        $mapping->cashfree_plan_version = $version;
        $mapping->cashfree_plan_id = $planId;
        $mapping->save();

        if (! $mapping->cashfree_plan_synced_at || $forceVerify) {
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $payload = $defaultPlan->buildCashfreePlanPayload($product, null, $planId);
                if ($this->registerPlanOnGateway($defaultPlan, $product, $planId, $payload)) {
                    $mapping->forceFill([
                        'cashfree_plan_version' => $version,
                        'cashfree_plan_id' => $planId,
                        'cashfree_plan_synced_at' => now(),
                    ])->save();
                    break;
                }

                if ($this->lastPlanSyncError && str_contains($this->lastPlanSyncError, 'pricing differs')) {
                    $version++;
                    $planId = $defaultPlan->expectedCashfreePlanId($product, $version);
                    $mapping->forceFill([
                        'cashfree_plan_version' => $version,
                        'cashfree_plan_id' => $planId,
                        'cashfree_plan_synced_at' => null,
                    ])->save();
                    continue;
                }

                break;
            }
        }

        return $mapping->refresh();
    }

    /**
     * Registers or verifies a subscription plan payload on Cashfree when credentials are configured.
     *
     * @param  ?array<string, mixed>  $payloadOverride
     */
    private function registerPlanOnGateway(ProductSubscriptionPlan $plan, Product $product, string $planId, ?array $payloadOverride = null): bool
    {
        $this->lastPlanSyncError = null;

        if (! $this->hasCredentials() || config('services.cashfree.env') === 'testing') {
            $this->lastPlanSyncError = ! $this->hasCredentials()
                ? 'Cashfree credentials are not configured.'
                : null;

            return false;
        }

        try {
            $this->ensurePlan($payloadOverride ?: $plan->buildCashfreePlanPayload($product, null, $planId));

            return true;
        } catch (\Throwable $e) {
            $this->lastPlanSyncError = $e->getMessage();
            Log::warning('Cashfree product plan pre-sync deferred.', [
                'product_subscription_plan_id' => $plan->id,
                'product_id' => $product->id,
                'cashfree_plan_id' => $planId,
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Builds deterministic price-safe Cashfree plan ID for a Diet SubscriptionPlan cycle.
     */
    public function dietCashfreePlanId(SubscriptionPlan $plan, string $cycle, float $price): string
    {
        $formatted = rtrim(rtrim(number_format(round($price, 2), 2, '.', ''), '0'), '.');
        $priceSlug = str_replace('.', '_', $formatted);

        return strtolower("{$plan->slug}_{$cycle}_{$priceSlug}");
    }

    /**
     * Ensures the priced Cashfree plan for a Diet SubscriptionPlan cycle exists on Cashfree.
     */
    public function ensureDietCyclePlan(SubscriptionPlan $plan, string $cycle, float $price): string
    {
        $cashfreePlanId = $this->dietCashfreePlanId($plan, $cycle, $price);
        if (! $this->hasCredentials() || config('services.cashfree.env') === 'testing') {
            return $cashfreePlanId;
        }

        $intervalType = $cycle === 'annually' ? 'YEAR' : 'MONTH';
        $intervals = $cycle === 'quarterly' ? 3 : 1;
        $maxCycles = match ($cycle) {
            'annually' => 10,
            'quarterly' => 20,
            default => 60,
        };
        $planName = ucwords(str_replace('_', ' ', $plan->slug.' '.$cycle.' '.$price));

        $payload = [
            'plan_id' => $cashfreePlanId,
            'plan_name' => mb_substr($planName, 0, 40),
            'plan_type' => 'PERIODIC',
            'plan_currency' => 'INR',
            'plan_recurring_amount' => round($price, 2),
            'plan_max_amount' => round($price, 2),
            'plan_max_cycles' => $maxCycles,
            'plan_intervals' => $intervals,
            'plan_interval_type' => $intervalType,
            'plan_note' => "NutriBuddy {$planName}",
        ];

        $this->ensurePlan($payload);

        return $cashfreePlanId;
    }

    /**
     * Pre-syncs active cycle prices of a Diet SubscriptionPlan to Cashfree after admin updates.
     */
    public function syncDietPlanCycles(SubscriptionPlan $plan): void
    {
        if (! $this->hasCredentials() || config('services.cashfree.env') === 'testing' || $plan->slug === 'basic') {
            return;
        }

        foreach (['monthly' => 'monthly_price', 'quarterly' => 'quarterly_price', 'annually' => 'annual_price'] as $cycle => $column) {
            $price = (float) ($plan->{$column} ?? 0);
            if ($price <= 0) {
                continue;
            }
            try {
                $this->ensureDietCyclePlan($plan, $cycle, $price);
            } catch (\Throwable $e) {
                Log::warning('Diet plan Cashfree sync deferred on admin update.', [
                    'diet_plan_id' => $plan->id,
                    'cycle' => $cycle,
                    'price' => $price,
                    'message' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * C1: Create Subscription Plan on Cashfree
     * POST /pg/plans
     */
    public function createPlan(array $data): array
    {
        $response = $this->client()->post($this->baseUrl().'/plans', $data);

        if (! $response->successful()) {
            Log::error('Cashfree createPlan failed', [
                'plan_id' => $data['plan_id'] ?? null,
                'status' => $response->status(),
                'message' => $response->json('message') ?? 'Gateway error',
            ]);
            throw new RuntimeException($response->json('message') ?? 'Failed to create plan on Cashfree.');
        }

        return $response->json();
    }

    /**
     * C2: Fetch Subscription Plan by ID
     * GET /pg/plans/{plan_id}
     */
    public function getPlan(string $planId, bool $logError = true): array
    {
        $response = $this->client()->get($this->baseUrl().'/plans/'.urlencode($planId));

        if (! $response->successful()) {
            if ($logError) {
                Log::error('Cashfree getPlan failed', [
                    'plan_id' => $planId,
                    'status' => $response->status(),
                    'response' => $response->json() ?: $response->body(),
                ]);
            }
            throw new RuntimeException($response->json('message') ?? 'Failed to fetch plan from Cashfree.');
        }

        return $response->json();
    }

    /**
     * C3: Create Subscription (Mandate / Recurring Session)
     * POST /pg/subscriptions
     */
    public function createSubscription(array $data): array
    {
        $response = $this->client()->post($this->baseUrl().'/subscriptions', $data);

        if (! $response->successful()) {
            Log::error('Cashfree createSubscription failed', [
                'subscription_id' => $data['subscription_id'] ?? null,
                'plan_id' => $data['plan_details']['plan_id'] ?? null,
                'status' => $response->status(),
                'message' => $response->json('message') ?? 'Gateway error',
            ]);
            throw new RuntimeException($response->json('message') ?? 'Failed to create subscription on Cashfree.');
        }

        return $response->json();
    }

    /**
     * C4: Fetch Subscription Status and Details
     * GET /pg/subscriptions/{subscription_id}
     */
    public function getSubscription(string $subscriptionId): array
    {
        $response = $this->client()->get($this->baseUrl().'/subscriptions/'.urlencode($subscriptionId));

        if (! $response->successful()) {
            Log::error('Cashfree getSubscription failed', [
                'subscription_id' => $subscriptionId,
                'status' => $response->status(),
                'response' => $response->json() ?: $response->body(),
            ]);
            throw new RuntimeException($response->json('message') ?? 'Failed to fetch subscription from Cashfree.');
        }

        return $response->json();
    }

    /**
     * C5: Manage Subscription (CANCEL, PAUSE, RESUME, CHANGE_PLAN)
     * POST /pg/subscriptions/{subscription_id}/manage
     */
    public function manageSubscription(string $subscriptionId, string $action, ?string $newPlanId = null): array
    {
        $normalizedAction = strtoupper($action);
        if ($normalizedAction === 'RESUME') {
            $normalizedAction = 'ACTIVATE';
        }
        $payload = ['action' => $normalizedAction];
        if ($newPlanId !== null && $normalizedAction === 'CHANGE_PLAN') {
            $payload['plan_id'] = $newPlanId;
        }

        $response = $this->client()->post(
            $this->baseUrl().'/subscriptions/'.urlencode($subscriptionId).'/manage',
            $payload
        );

        if (! $response->successful()) {
            Log::error('Cashfree manageSubscription failed', [
                'subscription_id' => $subscriptionId,
                'action' => $action,
                'status' => $response->status(),
                'response' => $response->json() ?: $response->body(),
            ]);
            throw new RuntimeException($response->json('message') ?? "Failed to {$action} subscription on Cashfree.");
        }

        return $response->json();
    }

    /**
     * C6: Fetch All Payments for a Subscription
     * GET /pg/subscriptions/{subscription_id}/payments
     */
    public function getSubscriptionPayments(string $subscriptionId): array
    {
        $response = $this->client()->get($this->baseUrl().'/subscriptions/'.urlencode($subscriptionId).'/payments');

        if (! $response->successful()) {
            Log::error('Cashfree getSubscriptionPayments failed', [
                'subscription_id' => $subscriptionId,
                'status' => $response->status(),
                'response' => $response->json() ?: $response->body(),
            ]);
            throw new RuntimeException($response->json('message') ?? 'Failed to fetch subscription payments.');
        }

        return $response->json();
    }

    /**
     * C7: Fetch Specific Payment Details
     * GET /pg/subscriptions/{subscription_id}/payments/{cf_payment_id}
     */
    public function getPayment(string $subscriptionId, string $cfPaymentId): array
    {
        $url = $this->baseUrl().'/subscriptions/'.urlencode($subscriptionId).'/payments/'.urlencode($cfPaymentId);
        $response = $this->client()->get($url);

        if (! $response->successful()) {
            Log::error('Cashfree getPayment failed', [
                'subscription_id' => $subscriptionId,
                'cf_payment_id' => $cfPaymentId,
                'status' => $response->status(),
                'response' => $response->json() ?: $response->body(),
            ]);
            throw new RuntimeException($response->json('message') ?? 'Failed to fetch payment details.');
        }

        return $response->json();
    }

    /**
     * Execute a synchronized pause, resume, or cancel transition across Cashfree,
     * Subscription, and DietSubscription so user and admin flows stay consistent.
     */
    public function transitionDietSubscription(
        ?Subscription $subscription,
        ?DietSubscription $dietSub,
        string $action,
        string $actor = 'user'
    ): void {
        $action = strtolower($action);
        [$cfAction, $dietStatus, $gwStatus] = match ($action) {
            'pause' => ['PAUSE', 'paused', 'PAUSED'],
            'resume' => ['ACTIVATE', 'active', 'ACTIVE'],
            'cancel' => ['CANCEL', 'cancelled', 'CANCELLED'],
            default => throw new RuntimeException("Unsupported subscription action: {$action}."),
        };

        $currentGwStatus = strtoupper(str_replace(' ', '_', (string) $subscription?->status));
        if ($action === 'resume') {
            if (in_array($currentGwStatus, ['CUSTOMER_PAUSED', 'CUSTOMER_CANCELLED'], true)) {
                $msg = $actor === 'admin'
                    ? 'This subscription was paused/cancelled by the customer from their UPI app. Under NPCI/RBI rules, only the customer can resume it from their payment app.'
                    : 'This subscription was paused/cancelled from your UPI app. Under NPCI/RBI rules, please resume or reactivate it directly from your UPI payment app.';
                throw new RuntimeException($msg);
            }

            if ($actor === 'admin' && $dietSub && strtolower((string) $dietSub->paused_by) === 'user') {
                throw new RuntimeException('This subscription was paused by the customer. Only the customer can resume it.');
            }
        }

        $subId = $subscription?->cashfree_subscription_id ?? $dietSub?->razorpay_order_id;
        if ($subId && str_starts_with($subId, 'sub_')) {
            try {
                $this->manageSubscription($subId, $cfAction);
            } catch (\Throwable $e) {
                if ($action === 'resume' && stripos($e->getMessage(), 'customer') !== false) {
                    $msg = $actor === 'admin'
                        ? 'This subscription was paused by the customer from their UPI app. Only the customer can resume it.'
                        : 'This subscription was paused from your UPI app. Please resume it directly from your payment app.';
                    throw new RuntimeException($msg, 0, $e);
                }

                throw new RuntimeException($e->getMessage(), 0, $e);
            }
        }

        $trackPausedBy = $dietSub
            && (array_key_exists('paused_by', $dietSub->getAttributes()) || DietSubscription::supportsPausedByColumn());

        if ($action === 'cancel') {
            $now = now();
            $subscription?->update([
                'cancel_at_period_end' => true,
                'cancelled_at' => $now,
                'status' => $gwStatus,
            ]);
            $dietUpdate = [
                'status' => $dietStatus,
                'cancelled_at' => $now,
            ];
            if ($trackPausedBy) {
                $dietUpdate['paused_by'] = null;
            }
            $dietSub?->update($dietUpdate);

            return;
        }

        $subscription?->update(['status' => $gwStatus]);
        $dietUpdate = ['status' => $dietStatus];
        if ($trackPausedBy) {
            $dietUpdate['paused_by'] = $action === 'pause' ? $actor : null;
        }
        $dietSub?->update($dietUpdate);
    }

    public function webhookTimestampIsValid(?string $timestamp, int $toleranceSeconds = 300): bool
    {
        if (! $timestamp || ! is_numeric($timestamp)) {
            return false;
        }

        $numeric = (float) $timestamp;
        $epochSeconds = $numeric > 9999999999 ? (int) floor($numeric / 1000) : (int) $numeric;

        return abs(time() - $epochSeconds) <= $toleranceSeconds;
    }

    /**
     * Verify Cashfree Webhook Signature (HMAC-SHA256)
     */
    public function verifyWebhookSignature(string $rawPayload, ?string $signature, ?string $timestamp): bool
    {
        if (empty($signature) || empty($timestamp) || empty($this->secretKey)) {
            return false;
        }

        $expectedSignature = base64_encode(hash_hmac('sha256', $timestamp.$rawPayload, $this->secretKey, true));

        return hash_equals($expectedSignature, $signature);
    }
}
