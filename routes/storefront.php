<?php

use App\Http\Controllers\Frontend\Checkout\CheckoutController as FrontendCheckoutController;
use App\Http\Controllers\Frontend\Storefront\BlogController;
use App\Http\Controllers\Frontend\Storefront\BroadcastController;
use App\Http\Controllers\Frontend\Storefront\ContactController as FrontendContactController;
use App\Http\Controllers\Frontend\Storefront\HomeController;
use App\Http\Controllers\Frontend\Storefront\NewsletterSubscriberController as FrontendNewsletterSubscriberController;
use App\Http\Controllers\Frontend\Storefront\ProductController;
use App\Http\Controllers\Frontend\Storefront\SiteSearchController;
use App\Http\Controllers\Frontend\ProductSubscriptionController;
use App\Http\Controllers\Api\Webhooks\ProductSubscriptionWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::view('/about', 'frontend.storefront.pages.about-us')->name('about');
Route::view('/ingredients', 'frontend.storefront.pages.ingredients')->name('ingredients');
Route::get('/podcast', [BroadcastController::class, 'index'])->name('broadcast');
Route::post('/podcast/question', [BroadcastController::class, 'storeQuestion'])->middleware('throttle:form-submit')->name('broadcast.question.store');
Route::post('/podcast/guest', [BroadcastController::class, 'storeGuest'])->middleware('throttle:form-submit')->name('broadcast.guest.store');
Route::permanentRedirect('/broadcast', '/podcast');
Route::get('/product', [ProductController::class, 'index'])->name('product');
// Whole-site search (header icon). /product?q= still searches products only.
Route::get('/search', SiteSearchController::class)->middleware('throttle:60,1')->name('search');
Route::get('/product/{slug}', [ProductController::class, 'show'])->name('product.show');
Route::get('/pincode/check', [ProductController::class, 'checkPincode'])->name('storefront.pincode.check');
Route::get('/diet-chart', function () {
    $plans = \App\Models\SubscriptionPlan::where('is_active', true)->get()->keyBy('slug');
    $hasActivePlan = false;
    $children = collect();
    $childActivePlans = [];

    if (auth()->check()) {
        $user = auth()->user();
        $holdingSubs = \App\Models\DietSubscription::query()
            ->where('user_id', $user->id)
            ->holding()
            ->with('subscriptionPlan')
            ->get();

        $hasActivePlan = $holdingSubs->contains(fn ($s) => $s->status === 'active')
            || \App\Models\DietSubscription::where('user_id', $user->id)
                ->where('status', 'completed')
                ->whereIn('payment_status', ['paid', 'free'])
                ->exists();

        $children = $user->children()->latest('id')->get();
        foreach ($holdingSubs as $sub) {
            if (! $sub->child_id) {
                continue;
            }
            $slug = strtolower((string) ($sub->subscriptionPlan?->slug ?: $sub->model));
            $rank = \App\Support\PlanAccess::rank($slug);
            $name = $sub->subscriptionPlan?->name ?: ucfirst($slug);
            $label = $sub->status === 'paused' ? "{$name} · Paused" : $name;
            if (! isset($childActivePlans[$sub->child_id]) || $rank > $childActivePlans[$sub->child_id]['rank']) {
                $childActivePlans[$sub->child_id] = ['slug' => $slug, 'rank' => $rank, 'name' => $name, 'label' => $label];
            }
        }
    }

    return view('frontend.nutrition.plan-selection', compact('plans', 'hasActivePlan', 'children', 'childActivePlans'));
})->name('diet_chart');

Route::middleware('auth')->group(function () {
    Route::post('/diet-chart/payment/create', [\App\Http\Controllers\Frontend\Nutrition\DietPaymentController::class, 'createOrder'])->name('diet.payment.create');
    Route::post('/diet-chart/payment/verify', [\App\Http\Controllers\Frontend\Nutrition\DietPaymentController::class, 'verifyPayment'])->name('diet.payment.verify');

    // Section 3 PDF Subscriptions APIs
    Route::middleware('throttle:checkout')->group(function () {
        Route::post('/api/subscriptions/checkout', [\App\Http\Controllers\Api\SubscriptionApiController::class, 'checkout'])->name('subscription.checkout');
        Route::post('/api/subscriptions/pause', [\App\Http\Controllers\Api\SubscriptionApiController::class, 'pause'])->name('subscription.pause');
        Route::post('/api/subscriptions/resume', [\App\Http\Controllers\Api\SubscriptionApiController::class, 'resume'])->name('subscription.resume');
        Route::post('/api/subscriptions/cancel', [\App\Http\Controllers\Api\SubscriptionApiController::class, 'cancel'])->name('subscription.cancel');
        Route::get('/api/subscriptions/current', [\App\Http\Controllers\Api\SubscriptionApiController::class, 'current'])->name('subscription.current');
    });
});

Route::match(['get', 'post'], '/diet-chart/payment/cashfree/return', [\App\Http\Controllers\Frontend\Nutrition\DietPaymentController::class, 'handleCashfreeReturn'])
    ->middleware('throttle:checkout')
    ->name('diet.payment.cashfree.return');
Route::post('/diet-chart/payment/cashfree/webhook', [\App\Http\Controllers\Frontend\Nutrition\DietPaymentController::class, 'handleCashfreeWebhook'])->name('diet.payment.cashfree.webhook');

// Section 3 PDF Subscriptions Verification & Webhook
Route::match(['get', 'post'], '/api/subscriptions/verify', [\App\Http\Controllers\Api\SubscriptionApiController::class, 'verify'])
    ->middleware('throttle:checkout')
    ->name('subscription.verify');
Route::post('/api/webhooks/cashfree', [\App\Http\Controllers\Api\SubscriptionApiController::class, 'webhook'])->name('cashfree.subscription.webhook');

Route::get('/blog', [BlogController::class, 'index'])->name('blog');
Route::view('/testimonials', 'frontend.storefront.pages.testimonials')->name('testimonials');
Route::get('/blog/{id}', [BlogController::class, 'show'])->name('blog.show');
Route::view('/privacy', 'frontend.storefront.pages.privacy')->name('privacy');
Route::view('/cookies', 'frontend.storefront.pages.cookies')->name('cookies');
Route::view('/return-policy', 'frontend.storefront.pages.return-policy')->name('return-policy');
Route::view('/terms', 'frontend.storefront.pages.terms')->name('terms');
Route::view('/cart', 'frontend.storefront.checkout.cart')->name('cart.page');

Route::get('/contact', [FrontendContactController::class, 'index'])->name('contact');
Route::post('/contact', [FrontendContactController::class, 'store'])->middleware('throttle:form-submit')->name('contact.store');

// Product Subscribe & Save Pipeline (Isolated Pipeline)
Route::middleware('auth')->group(function () {
    Route::get('/subscribe/checkout', [ProductSubscriptionController::class, 'checkout'])->name('subscribe.checkout');
    Route::post('/subscribe/initiate', [ProductSubscriptionController::class, 'initiate'])->middleware('throttle:checkout')->name('subscribe.initiate');
    Route::get('/subscribe/payment/return', [ProductSubscriptionController::class, 'return'])->middleware('throttle:checkout')->name('subscribe.return');
    Route::get('/subscribe/intent/{uuid}/status', [ProductSubscriptionController::class, 'intentStatus'])->middleware('throttle:checkout')->name('subscribe.intent.status');
});
// Cashfree cross-site AutoPay redirects may POST back (SameSite=Lax drops cookies on cross-site POST); convert via 303 PRG to authenticated GET.
Route::post('/subscribe/payment/return', [ProductSubscriptionController::class, 'postReturnRedirect'])
    ->middleware('throttle:checkout')
    ->name('subscribe.return.post');
Route::post('/webhooks/cashfree/product-subscription', [ProductSubscriptionWebhookController::class, 'handle'])->name('webhooks.cashfree.product-subscription');
Route::post('/newsletter/subscribe', [FrontendNewsletterSubscriberController::class, 'store'])->middleware('throttle:form-submit')->name('newsletter.subscribe');

Route::prefix('/guest/checkout')->name('guest.checkout.')->middleware('throttle:checkout')->group(function () {
    Route::post('/summary', [FrontendCheckoutController::class, 'guestSummary'])->name('summary');
});
