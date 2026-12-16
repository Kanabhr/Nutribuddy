<?php

namespace App\Http\Controllers\Frontend\Nutrition;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\CreateDietPaymentRequest;
use App\Http\Requests\Frontend\VerifyDietPaymentRequest;
use App\Services\Nutrition\DietPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DietPaymentController extends Controller
{
    public function createOrder(CreateDietPaymentRequest $request, DietPaymentService $payments): JsonResponse
    {
        return $this->jsonResult($payments->createOrder($request->user(), $request->validated()));
    }

    public function verifyPayment(VerifyDietPaymentRequest $request, DietPaymentService $payments): JsonResponse
    {
        $result = $payments->verifyRazorpayPayment($request->user(), $request->validated());

        // Add a questionnaire_url to the JSON so the frontend JS can redirect there
        // when needs_questionnaire is true, without the controller knowing the route.
        if (($result['success'] ?? false) && ($result['needs_questionnaire'] ?? false)) {
            $childId = $result['child_id'] ?? null;
            $planSlug = $result['plan_slug'] ?? null;
            $result['questionnaire_url'] = $childId
                ? route('frontend.nutrition.questionnaire.child', $childId).'?plan='.urlencode((string) $planSlug)
                : route('frontend.nutrition.questionnaire').'?plan='.urlencode((string) $planSlug);
        }

        return $this->jsonResult($result);
    }

    public function handleCashfreeReturn(Request $request, DietPaymentService $payments)
    {
        // Convert cross-site Cashfree POST redirects into 303 GET so SameSite=Lax session cookies survive.
        if ($request->isMethod('post')) {
            $params = array_filter([
                'order_id' => $request->input('order_id') ?: $request->query('order_id'),
                'subscription_id' => $request->input('subscription_id') ?: $request->query('subscription_id'),
            ], fn ($v) => filled($v));

            return redirect()->route('diet.payment.cashfree.return', $params, 303);
        }

        if (! $request->user()) {
            return redirect()->guest(route('frontend.login'));
        }

        $orderId = $request->query('order_id');
        $subscriptionId = $request->query('subscription_id');

        $result = $payments->confirmCashfreeReturn($orderId, $subscriptionId, $request->user());

        if (! empty($result['forbidden'])) {
            abort(403, $result['message']);
        }

        if (! $result['success']) {
            $flashType = ! empty($result['pending_approval']) ? 'info' : 'error';

            return redirect()->route('diet_chart')->with($flashType, $result['message']);
        }

        // Rule 1: if the purchased plan needs more answers, send the user to the questionnaire.
        if ($result['needs_questionnaire'] ?? false) {
            $childId  = $result['child_id'] ?? null;
            $planSlug = $result['plan_slug'] ?? null;

            if ($childId && $planSlug) {
                // Append ?plan=<slug> so QuestionnaireController::showForChild() can
                // enter the upgrade-filter branch and show only the higher-level
                // questions (Plus/Pro/Premium above the child's existing Basic level).
                // Without this parameter showForChild() falls back to reading the
                // child's current model_level ('basic'), passes plan=basic into show(),
                // and the user sees all 12 Basic questions instead of the ~9 Plus ones.
                $url = route('frontend.nutrition.questionnaire.child', $childId)
                    . '?plan=' . urlencode((string) $planSlug);

                return redirect($url)
                    ->with('info', 'Payment successful! Please answer a few more questions to complete your plan.');
            }

            return redirect(
                route('frontend.nutrition.questionnaire') . '?plan=' . urlencode((string) $planSlug)
            )->with('info', 'Payment successful! Please complete the questionnaire to generate your plan.');
        }

        return redirect()->route('nutrition.index', ['child_id' => $result['child_id']]);
    }

    public function handleCashfreeWebhook(Request $request, DietPaymentService $payments): JsonResponse
    {
        $signature = $request->header('x-webhook-signature');
        $timestamp = $request->header('x-webhook-timestamp');
        $rawBody = (string) $request->getContent();

        $cfSub = app(\App\Services\Payments\CashfreeSubscriptionService::class);
        if (! $cfSub->verifyWebhookSignature($rawBody, $signature, $timestamp)) {
            return response()->json(['message' => 'Invalid webhook signature.'], 400);
        }

        if (! $cfSub->webhookTimestampIsValid($timestamp, 300)) {
            return response()->json(['message' => 'Expired webhook timestamp.'], 400);
        }

        $payload = $request->all();
        $eventType = strtoupper((string) ($payload['type'] ?? $payload['event'] ?? 'UNKNOWN'));
        $subDetails = $payload['data']['subscription_details'] ?? [];
        $subId = $subDetails['subscription_id'] ?? null;
        $orderData = $payload['data']['order'] ?? [];
        $orderId = $orderData['order_id'] ?? $subId;
        $cfPaymentId = (string) ($payload['data']['payment']['cf_payment_id'] ?? $payload['data']['payment_details']['cf_payment_id'] ?? '');
        $eventKey = 'cfdiet:'.hash('sha256', "{$eventType}:{$orderId}:{$cfPaymentId}:{$timestamp}");

        $existingWebhook = \App\Models\WebhookEvent::where('event_key', $eventKey)->first();
        if ($existingWebhook && $existingWebhook->processed) {
            return response()->json(['status' => 'already_processed']);
        }

        $webhookEvent = \App\Models\WebhookEvent::updateOrCreate(
            ['event_key' => $eventKey],
            [
                'event_type' => $eventType,
                'payload' => ['type' => $eventType, 'order_id' => $orderId, 'cf_payment_id' => $cfPaymentId ?: null],
                'processed' => false,
                'received_at' => now(),
            ]
        );

        if ($orderId) {
            $subscription = \App\Models\DietSubscription::where('razorpay_order_id', $orderId)->first();
            if ($subscription && $subscription->payment_status !== 'paid') {
                $payments->confirmCashfreeReturn($orderId, (string) $subscription->id);
            }
        }

        $webhookEvent->update(['processed' => true]);

        return response()->json(['status' => 'ok']);
    }

    private function jsonResult(array $result): JsonResponse
    {
        $status = $result['_status'] ?? 200;
        unset($result['_status']);

        return response()->json($result, $status);
    }
}
