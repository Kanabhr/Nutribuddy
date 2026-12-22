<?php

namespace App\Http\Controllers\Frontend\Checkout;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\CheckoutGuestSummaryRequest;
use App\Http\Requests\Frontend\CheckoutPlaceOrderRequest;
use App\Http\Requests\Frontend\CheckoutStoreRequest;
use App\Http\Requests\Frontend\CheckoutSummaryRequest;
use App\Http\Requests\Frontend\SendCodOtpRequest;
use App\Models\Cart;
use App\Models\CheckoutIntent;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Services\Checkout\CheckoutSummaryService;
use App\Services\Checkout\CodOtpService;
use App\Services\Checkout\OrderPlacementService;
use App\Services\Checkout\StateCityService;
use App\Services\Payments\CashfreePaymentService;
use App\Services\Payments\RazorpayPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function index(StateCityService $stateCityService): \Illuminate\View\View|\Illuminate\Http\RedirectResponse
    {
        $retryIntent = null;
        if (request()->boolean('payment_failed') && request()->filled('intent') && auth()->check()) {
            $retryIntent = CheckoutIntent::query()
                ->where('user_id', auth()->id())
                ->where('uuid', request()->query('intent'))
                ->where('status', 'failed')
                ->first();
        }

        // A verified failed online intent may restore the COD-to-prepaid choice that
        // was accepted before payment. A normal checkout visit starts a new choice.
        session()->forget([
            CheckoutSummaryService::COD_SELECTED_SESSION_KEY,
            CheckoutSummaryService::PREPAID_SWITCH_CONFIRMED_SESSION_KEY,
        ]);
        $retrySnapshot = $retryIntent?->payload_snapshot ?? [];
        $retryPricing = is_array($retrySnapshot['pricing'] ?? null) ? $retrySnapshot['pricing'] : [];
        $retryPrepaidOfferAccepted = (bool) ($retrySnapshot['cod_selected_first'] ?? false)
            && (float) ($retryPricing['online_switch_discount'] ?? 0) > 0;
        if ($retryPrepaidOfferAccepted) {
            session()->put([
                CheckoutSummaryService::COD_SELECTED_SESSION_KEY => true,
                CheckoutSummaryService::PREPAID_SWITCH_CONFIRMED_SESSION_KEY => true,
            ]);
        }

        $states = $stateCityService->checkoutStates();
        $savedAddresses = collect();

        if (auth()->check()) {
            $cart = Cart::where('user_id', auth()->id())->withCount('items')->first();
            if (!$cart || $cart->items_count < 1) {
                return redirect()
                    ->route('cart.page')
                    ->with('warning', 'Please add at least one item to your cart before checkout.');
            }

            $savedAddresses = CustomerAddress::where('user_id', auth()->id())
                ->latest()
                ->get();
        }

        return view('frontend.storefront.checkout.checkout', compact('savedAddresses', 'states', 'retryPrepaidOfferAccepted'));
    }

    public function getCities(string $stateCode, StateCityService $stateCityService): JsonResponse
    {
        $cities = $stateCityService->checkoutCitiesForState($stateCode);

        if ($cities === null) {
            return response()->json(['cities' => []], 404);
        }

        return response()->json(['cities' => $cities]);
    }

    public function store(CheckoutStoreRequest $request): \Illuminate\Http\RedirectResponse
    {
        $request->session()->put('checkout_details', $request->validated());

        return redirect()
            ->route('checkout.index')
            ->with('success', 'Checkout details saved successfully.');
    }

    public function summary(CheckoutSummaryRequest $request, CheckoutSummaryService $checkoutSummaryService): JsonResponse
    {
        return response()->json(
            $checkoutSummaryService->forUser($request->user(), $request->validated())
        );
    }

    public function guestSummary(CheckoutGuestSummaryRequest $request, CheckoutSummaryService $checkoutSummaryService): JsonResponse
    {
        return response()->json(
            $checkoutSummaryService->forGuest(
                $request->validated('items'),
                $request->validated('coupon_code'),
                $request->validated('shipping_state')
            )
        );
    }

    public function sendCodOtp(SendCodOtpRequest $request, CodOtpService $codOtpService): JsonResponse
    {
        $address = CustomerAddress::where('user_id', $request->user()->id)->findOrFail($request->validated('address_id'));
        $result = $codOtpService->sendOtp($request->user(), $address);

        return response()->json($result);
    }

    public function placeOrder(
        CheckoutPlaceOrderRequest $request,
        OrderPlacementService $orderPlacementService,
        CashfreePaymentService $cashfreePaymentService,
        \App\Services\Payments\RazorpayPaymentService $razorpayPaymentService
    ): JsonResponse
    {
        $paymentMethod = $request->validated('payment_method') ?? null;
        $paymentData = [];

        try {
            $payload = $orderPlacementService->place(
                $request->user(),
                $request->validated(),
                function ($subject) use ($request, $paymentMethod, $cashfreePaymentService, $razorpayPaymentService, &$paymentData) {
                    if ($subject instanceof CheckoutIntent) {
                        if ($paymentMethod === 'cashfree') {
                            $cashfreeOrder = $cashfreePaymentService->createOrderForIntent($subject, $request->user());
                            $paymentData = [
                                'provider' => 'cashfree',
                                'mode' => $cashfreePaymentService->environment(),
                                'payment_session_id' => $cashfreeOrder['payment_session_id'],
                                'intent_uuid' => $subject->uuid,
                            ];
                        } elseif ($paymentMethod === 'razorpay') {
                            $razorpayOrder = $razorpayPaymentService->createOrderForIntent($subject, $request->user());
                            $paymentData = [
                                'provider' => 'razorpay',
                                'razorpay_order_id' => $razorpayOrder['id'],
                                'razorpay_key_id' => config('services.razorpay.key_id'),
                                'intent_uuid' => $subject->uuid,
                            ];
                        }

                        return;
                    }

                    if ($paymentMethod === 'cashfree') {
                        $cashfreeOrder = $cashfreePaymentService->createOrder($subject);
                        $paymentData = [
                            'provider' => 'cashfree',
                            'mode' => $cashfreePaymentService->environment(),
                            'payment_session_id' => $cashfreeOrder['payment_session_id'],
                        ];
                    } elseif ($paymentMethod === 'razorpay') {
                        $razorpayOrder = $razorpayPaymentService->createOrder($subject);
                        $paymentData = [
                            'provider' => 'razorpay',
                            'razorpay_order_id' => $razorpayOrder['id'],
                            'razorpay_key_id' => config('services.razorpay.key_id'),
                        ];
                    }
                }
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $requestId = (string) \Illuminate\Support\Str::uuid();

            \Illuminate\Support\Facades\Log::error('Order placement failed: ' . $e->getMessage(), [
                'request_id' => $requestId,
                'user_id' => $request->user()?->id,
                'payment_method' => $paymentMethod,
                'exception' => $e,
            ]);

            $statusCode = match (true) {
                $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface => $e->getStatusCode(),
                $e instanceof \InvalidArgumentException => 422,
                $e instanceof \RuntimeException => 502,
                default => 500,
            };

            $isCod = $paymentMethod === 'cod';
            $defaultMessage = $isCod ? 'Unable to place order. Please try again.' : 'Unable to start payment. Please try again.';
            $defaultCode = $isCod ? 'ORDER_PLACEMENT_FAILED' : 'PAYMENT_INIT_FAILED';

            $message = ($e instanceof \RuntimeException || $e instanceof \InvalidArgumentException)
                ? $e->getMessage()
                : $defaultMessage;
            if ($e instanceof \RuntimeException || $e instanceof \InvalidArgumentException) {
                $message = $e->getMessage();
            } else {
                $message = $defaultMessage;
            }

            return response()->json([
                'success' => false,
                'code' => $defaultCode,
                'message' => $message,
                'request_id' => $requestId,
            ], $statusCode);
        }

        if (!empty($paymentData)) {
            $payload['payment'] = $paymentData;
            $payload['message'] = ucfirst($paymentMethod) . ' payment initiated.';
        }

        return response()->json($payload);
    }

    public function markPaymentFailed(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'intent_uuid' => ['nullable', 'string', 'max:120'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if (! empty($validated['intent_uuid'])) {
            $intent = CheckoutIntent::query()
                ->where('user_id', $request->user()->id)
                ->where('uuid', $validated['intent_uuid'])
                ->first();

            // Never clobber an intent that is already completed, stock_conflict, or actively processing bank auth.
            if ($intent && $intent->status === 'initiated') {
                $intent->forceFill([
                    'status' => 'failed',
                    'failure_reason' => $validated['reason'] ?? 'Payment was cancelled or failed.',
                ])->save();
            }
        }

        return response()->json([
            'success' => true,
            'can_retry' => true,
            'message' => 'Your cart is preserved. You can retry payment or pick another method.',
        ]);
    }

    /**
     * Waiting screen for online checkout intents awaiting async bank / UPI confirmation.
     * GET /user/checkout/intent/{uuid}/processing
     */
    public function processing(Request $request, string $uuid): View|RedirectResponse
    {
        $intent = CheckoutIntent::query()
            ->where('user_id', $request->user()->id)
            ->where('uuid', $uuid)
            ->firstOrFail();

        if ($intent->status === 'completed' && $intent->order_id) {
            return redirect()->route('user.orders.detail-page', $intent->order_id)
                ->with('success', 'Payment successful. Your order is confirmed.');
        }

        if ($intent->status === 'stock_conflict') {
            return redirect()->route('checkout.index', ['payment_conflict' => 1, 'intent' => $intent->uuid])
                ->with('error', $intent->failure_reason ?: 'Item went out of stock during payment; an automatic refund is queued.');
        }

        if (in_array($intent->status, ['failed', 'expired'], true)) {
            return redirect()->route('checkout.index', ['payment_failed' => 1, 'intent' => $intent->uuid])
                ->with('error', ($intent->failure_reason ?: 'Payment was not completed.').' Your cart items are safe — please retry.');
        }

        return view('frontend.storefront.checkout.processing', compact('intent'));
    }

    /**
     * Live status polling endpoint used by checkout verification recovery screens.
     * GET /user/checkout/intent/{uuid}/status
     */
    public function intentStatus(
        Request $request,
        string $uuid,
        CashfreePaymentService $cashfree,
        RazorpayPaymentService $razorpay,
        OrderPlacementService $placement
    ): JsonResponse {
        $intent = CheckoutIntent::query()
            ->where('user_id', $request->user()->id)
            ->where('uuid', $uuid)
            ->firstOrFail();

        if (in_array($intent->status, ['initiated', 'processing'], true)) {
            $cooldownKey = 'poll_cd:checkout:'.$intent->uuid;
            if (Cache::add($cooldownKey, 1, 10)) {
                $lock = Cache::lock('poll_lock:checkout:'.$intent->uuid, 5);
                if ($lock->get()) {
                    try {
                        $intent->refresh();
                        if (in_array($intent->status, ['initiated', 'processing'], true)) {
                            if ($intent->payment_method === 'cashfree' && $cashfree->hasCredentials()) {
                                $cashfree->syncIntentStatus($intent, $placement);
                            } elseif ($intent->payment_method === 'razorpay' && config('services.razorpay.key_id') && config('services.razorpay.key_secret')) {
                                $razorpay->syncIntentStatus($intent, $placement);
                            }
                            $intent->refresh();
                        }
                    } catch (\Throwable $e) {
                        Log::warning('Checkout intent status poll transient failure.', [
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
            'order_id' => $intent->order_id,
            'message' => $intent->failure_reason,
            'redirect_url' => match (true) {
                $intent->status === 'completed' && $intent->order_id => route('user.orders.detail-page', $intent->order_id),
                $intent->status === 'stock_conflict' => route('checkout.index', ['payment_conflict' => 1, 'intent' => $intent->uuid]),
                in_array($intent->status, ['failed', 'expired'], true) => route('checkout.index', ['payment_failed' => 1, 'intent' => $intent->uuid]),
                default => null,
            },
        ]);
    }
}
