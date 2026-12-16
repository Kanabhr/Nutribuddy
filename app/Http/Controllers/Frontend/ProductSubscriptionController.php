<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\InitiateProductSubscriptionRequest;
use App\Models\ProductSubscriptionIntent;
use App\Services\Subscriptions\ProductSubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class ProductSubscriptionController extends Controller
{
    public function __construct(
        private readonly ProductSubscriptionService $subscriptionService
    ) {}

    /**
     * Dedicated Subscribe & Save Checkout Page.
     * GET /subscribe/checkout
     */
    public function checkout(Request $request): View|RedirectResponse
    {
        if (! auth()->check()) {
            return redirect()->guest(route('frontend.login'))
                ->with('info', 'Please sign in or create an account to start your subscription.');
        }

        $planId = (int) $request->query('plan_id', 0);
        $variantId = (int) $request->query('variant_id', 0);
        $addressId = $request->query('address_id') ? (int) $request->query('address_id') : null;
        $months = $request->query('months') ? (int) $request->query('months') : null;

        if ($planId <= 0 && $variantId > 0) {
            $resolved = $this->subscriptionService->resolveFallbackPlanIdForVariant($variantId, $months);
            if (! $resolved['plan_id']) {
                return redirect()
                    ->route('product.show', $resolved['variant']->product->slug)
                    ->with('error', 'No active subscription plans are configured for this product yet.');
            }
            $planId = (int) $resolved['plan_id'];
        }

        $viewData = $this->subscriptionService->prepareCheckout(
            $request->user(),
            $planId,
            $variantId,
            $addressId
        );

        return view('frontend.storefront.subscription.checkout', $viewData);
    }

    /**
     * Initiate Cashfree AutoPay Subscription Mandate.
     * POST /subscribe/initiate
     */
    public function initiate(InitiateProductSubscriptionRequest $request): JsonResponse
    {
        try {
            $payload = $this->subscriptionService->initiate(
                $request->user(),
                $request->validated()
            );

            return response()->json($payload);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->validator->errors()->first() ?: 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Cashfree product subscription initiation failed.', [
                'user_id' => $request->user()?->id,
                'plan_id' => $request->input('plan_id'),
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Unable to start subscription AutoPay right now. Please try again.',
            ], 502);
        }
    }

    /**
     * Converts cross-site Cashfree POST redirects into a 303 top-level GET
     * so SameSite=Lax session cookies are preserved for authentication & ownership verification.
     * POST /subscribe/payment/return
     */
    public function postReturnRedirect(Request $request): RedirectResponse
    {
        $rawSubRef = (string) ($request->query('sub_ref')
            ?: $request->input('sub_ref')
            ?: $request->input('cf_sub_reference')
            ?: $request->input('subscription_id')
            ?: '');
        $subRef = preg_replace('/[^A-Za-z0-9_\-]/', '', $rawSubRef) ?: '';

        return redirect()->route(
            'subscribe.return',
            $subRef !== '' ? ['sub_ref' => $subRef] : [],
            303
        );
    }

    /**
     * Handle Customer Return after Cashfree AutoPay Mandate Authorization.
     * GET /subscribe/payment/return
     */
    public function return(Request $request): View|RedirectResponse
    {
        if (! $request->user()) {
            return redirect()->guest(route('frontend.login'));
        }

        $subRef = (string) $request->query('sub_ref', '');
        $simulated = $request->boolean('simulated')
            && app()->environment('testing')
            && app()->runningUnitTests();

        try {
            $result = $this->subscriptionService->verifyReturn($request->user(), $subRef, $simulated);
        } catch (\Throwable $e) {
            Log::error('Cashfree product subscription return verification failed.', [
                'user_id' => $request->user()?->id,
                'sub_ref' => $subRef,
                'message' => $e->getMessage(),
            ]);

            return redirect()->route('order')
                ->with('warning', 'Unable to verify subscription payment right now. Your subscription will activate automatically once confirmed.');
        }

        if (! $result['subscription'] && empty($result['intent'])) {
            return redirect()->route('order')->with('error', 'Subscription not found.');
        }

        if (in_array($result['status'], ['FAILED', 'CANCELLED', 'EXPIRED'], true)) {
            return redirect()->route('subscribe.checkout', array_filter([
                'plan_id' => $result['intent']?->plan_id ?? $result['subscription']?->plan_id,
                'variant_id' => $result['intent']?->variant_id ?? $result['subscription']?->variant_id,
            ]))->with('warning', $result['message'] ?: 'Subscription AutoPay was not completed. Please try again.');
        }

        return view('frontend.storefront.subscription.confirmation', [
            'subscription' => $result['subscription'],
            'intent' => $result['intent'] ?? null,
            'fulfilledOrder' => $result['fulfilledOrder'],
            'verificationMessage' => $result['message'],
            'verificationStatus' => $result['status'],
        ]);
    }

    /**
     * Poll pre-auth ProductSubscriptionIntent status during BANK_APPROVAL_PENDING / INITIALIZED states.
     * GET /subscribe/intent/{uuid}/status
     */
    public function intentStatus(Request $request, string $uuid): JsonResponse
    {
        $intent = ProductSubscriptionIntent::with(['product.taxRate', 'variant', 'plan'])
            ->where('uuid', $uuid)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        if (! $intent->product_subscription_id && in_array($intent->status, ['initiated', 'bank_approval_pending'], true)) {
            $cooldownKey = 'poll_cd:psub:'.$intent->uuid;
            if (Cache::add($cooldownKey, 1, 10)) {
                $lock = Cache::lock('poll_lock:psub:'.$intent->uuid, 5);
                if ($lock->get()) {
                    try {
                        $intent->refresh();
                        if (! $intent->product_subscription_id && in_array($intent->status, ['initiated', 'bank_approval_pending'], true)) {
                            $this->subscriptionService->syncIntentFromGateway($intent);
                            $intent->refresh();
                        }
                    } catch (\Throwable $e) {
                        Log::warning('ProductSubscription intent status poll transient failure.', [
                            'intent_uuid' => $intent->uuid,
                            'message' => $e->getMessage(),
                        ]);
                    } finally {
                        $lock->release();
                    }
                }
            }
        }

        return response()->json([
            'status' => $intent->status,
            'gateway_status' => $intent->gateway_status,
            'redirect_url' => $intent->product_subscription_id
                ? route('user.product-subscriptions.show', $intent->product_subscription_id)
                : null,
        ]);
    }
}
