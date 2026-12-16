<?php

namespace App\Http\Controllers\Frontend\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\ManageProductSubscriptionRequest;
use App\Models\ProductSubscription;
use App\Services\PricingService;
use App\Services\Subscriptions\ProductSubscriptionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserProductSubscriptionController extends Controller
{
    public function __construct(
        private readonly ProductSubscriptionService $subscriptionService,
        private readonly PricingService $pricingService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $subscriptions = ProductSubscription::with([
            'product.primaryImage',
            'product.taxRate',
            'variant',
            'plan.freeGiftVariant.product',
            'orders' => fn ($q) => $q->orderBy('subscription_cycle')->latest('id'),
        ])
            ->where('user_id', $user->id)
            ->latest('id')
            ->paginate(12);

        $counts = [
            'active' => ProductSubscription::where('user_id', $user->id)->where('status', 'ACTIVE')->count(),
            'paused' => ProductSubscription::where('user_id', $user->id)->whereIn('status', ['PAUSED', 'CUSTOMER_PAUSED'])->count(),
            'total' => ProductSubscription::where('user_id', $user->id)->count(),
        ];

        return view('frontend.account.product-subscriptions.index', compact('subscriptions', 'counts'));
    }

    public function show(Request $request, ProductSubscription $subscription): View
    {
        abort_unless((int) $subscription->user_id === (int) $request->user()->id, 403);

        $subscription->load([
            'product.primaryImage',
            'product.taxRate',
            'variant',
            'plan.freeGiftVariant.product',
        ]);

        $cycleOrders = $subscription->orders()
            ->with('items')
            ->orderBy('subscription_cycle')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $nextCyclePricing = $subscription->product
            ? $this->pricingService->calculateSubscriptionCharge(
                $subscription->product,
                $subscription->nextCycleAmount(),
                $subscription->shipping_address['state'] ?? null,
                false
            )
            : null;

        return view('frontend.account.product-subscriptions.show', compact('subscription', 'nextCyclePricing', 'cycleOrders'));
    }

    public function pause(ManageProductSubscriptionRequest $request, ProductSubscription $subscription): JsonResponse|RedirectResponse
    {
        return $this->runLifecycleAction(
            $request,
            $subscription,
            fn () => $this->subscriptionService->pause($request->user(), $subscription, $request->validated('reason')),
            'Subscription AutoPay paused. No recurring debit will happen until you resume.'
        );
    }

    public function resume(ManageProductSubscriptionRequest $request, ProductSubscription $subscription): JsonResponse|RedirectResponse
    {
        return $this->runLifecycleAction(
            $request,
            $subscription,
            fn () => $this->subscriptionService->resume($request->user(), $subscription),
            'Subscription AutoPay resumed cleanly.'
        );
    }

    public function cancel(ManageProductSubscriptionRequest $request, ProductSubscription $subscription): JsonResponse|RedirectResponse
    {
        return $this->runLifecycleAction(
            $request,
            $subscription,
            fn () => $this->subscriptionService->cancel($request->user(), $subscription, $request->validated('reason')),
            'Subscription AutoPay cancelled. Already paid orders will still be delivered.'
        );
    }

    public function sync(ManageProductSubscriptionRequest $request, ProductSubscription $subscription): JsonResponse|RedirectResponse
    {
        return $this->runLifecycleAction(
            $request,
            $subscription,
            fn () => $this->subscriptionService->syncFromGateway($subscription),
            'Subscription status synced with Cashfree.'
        );
    }

    public function renew(Request $request, ProductSubscription $subscription): RedirectResponse
    {
        abort_unless((int) $subscription->user_id === (int) $request->user()->id, 403);

        try {
            $params = $this->subscriptionService->prepareRenewParams($request->user(), $subscription);

            return redirect()->route('subscribe.checkout', array_filter($params));
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function statementDownload(Request $request, ProductSubscription $subscription)
    {
        abort_unless(
            (int) $subscription->user_id === (int) $request->user()->id || $request->user()->role === 'admin',
            403
        );

        $subscription->load([
            'user',
            'product.taxRate',
            'variant',
            'plan',
            'orders' => fn ($q) => $q->with('items')->where('status', '!=', 'cancelled')->orderBy('subscription_cycle')->orderBy('id'),
        ]);

        $filename = 'subscription-statement-' . ($subscription->cf_sub_reference ?: $subscription->id) . '.pdf';

        return Pdf::loadView('pdf.subscriptions.product-statement', [
            'subscription' => $subscription,
        ])->setPaper('a4')->download($filename);
    }

    private function runLifecycleAction(
        Request $request,
        ProductSubscription $subscription,
        callable $action,
        string $successMessage
    ): JsonResponse|RedirectResponse {
        try {
            $updated = $action();
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'status' => $updated->status,
                'message' => $successMessage,
            ]);
        }

        return back()->with('success', $successMessage);
    }
}
