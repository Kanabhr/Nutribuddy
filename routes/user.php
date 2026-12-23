<?php

use App\Http\Controllers\Frontend\Account\UserAddressController;
use App\Http\Controllers\Frontend\Account\UserCouponController;
use App\Http\Controllers\Frontend\Account\UserDashboardController;
use App\Http\Controllers\Frontend\Account\UserInvoiceController;
use App\Http\Controllers\Frontend\Account\UserOrderController;
use App\Http\Controllers\Frontend\Account\UserProductSubscriptionController;
use App\Http\Controllers\Frontend\Account\UserProfileController;
use App\Http\Controllers\Frontend\Account\UserReturnController;
use App\Http\Controllers\Frontend\Account\UserSupportTicketController;
use App\Http\Controllers\Frontend\Account\UserWalletController;
use App\Http\Controllers\Frontend\Checkout\CartController as FrontendCartController;
use App\Http\Controllers\Frontend\Checkout\CheckoutController as FrontendCheckoutController;
use App\Http\Controllers\Frontend\Nutrition\AssessmentController;
use App\Http\Controllers\Frontend\Nutrition\ChildCheckInController;
use App\Http\Controllers\Frontend\Nutrition\ChildProfileController;
use App\Http\Controllers\Frontend\Nutrition\DietSubscriptionInvoiceController;
use App\Http\Controllers\Frontend\Nutrition\NutritionBackupController;
use App\Http\Controllers\Frontend\Nutrition\NutritionController;
use App\Http\Controllers\Frontend\Storefront\ProductReviewController;
use App\Http\Controllers\Frontend\Storefront\SupplementController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::prefix('/user/cart')->name('user.cart.')->middleware('throttle:cart')->group(function () {
        Route::get('/', [FrontendCartController::class, 'index'])->name('index');
        Route::post('/', [FrontendCartController::class, 'store'])->name('store');
        Route::patch('/items/{itemId}', [FrontendCartController::class, 'update'])->name('items.update');
        Route::delete('/items/{itemId}', [FrontendCartController::class, 'destroy'])->name('items.destroy');
    });

    Route::prefix('/user/checkout')->name('user.checkout.')->middleware('throttle:checkout')->group(function () {
        Route::post('/summary', [FrontendCheckoutController::class, 'summary'])->name('summary');
        Route::post('/cod/send-otp', [FrontendCheckoutController::class, 'sendCodOtp'])->name('cod.send-otp');
        Route::post('/place-order', [FrontendCheckoutController::class, 'placeOrder'])->middleware('throttle:order-submit')->name('place-order');
        Route::post('/payment-failed', [FrontendCheckoutController::class, 'markPaymentFailed'])->name('payment-failed');
        Route::get('/intent/{uuid}/processing', [FrontendCheckoutController::class, 'processing'])->name('processing');
        Route::get('/intent/{uuid}/status', [FrontendCheckoutController::class, 'intentStatus'])->name('intent-status');
    });

    Route::prefix('/user/addresses')->name('user.addresses.')->group(function () {
        Route::get('/', [UserAddressController::class, 'index'])->name('index');
        Route::get('/create', [UserAddressController::class, 'create'])->name('create');
        Route::post('/', [UserAddressController::class, 'store'])->name('store');
        Route::get('/{address}/edit', [UserAddressController::class, 'edit'])->name('edit');
        Route::patch('/{address}', [UserAddressController::class, 'update'])->name('update');
        Route::patch('/{address}/default', [UserAddressController::class, 'setDefault'])->name('set-default');
        Route::delete('/{address}', [UserAddressController::class, 'destroy'])->name('destroy');
    });

    // User-facing pages use one stable URL prefix; route names stay unchanged for callers.
    Route::prefix('/user/pages')->group(function () {
        Route::view('/change-password', 'frontend.account.change-password')->name('change-password');
        Route::view('/orders', 'frontend.account.orders.index')->name('order');
        Route::get('/personal-info', [UserAddressController::class, 'index'])->name('personal-info');
        Route::get('/coupons', [UserCouponController::class, 'index'])->name('my-coupons');
        Route::get('/subscriptions', function (\Illuminate\Http\Request $request) {
            $user          = auth()->user();
            $children      = $user->children()->latest()->get();
            $subscriptions = $user->dietSubscriptions()->with('child', 'subscriptionPlan')->latest()->latest('id')->get();
            $billingHistory = $user->dietSubscriptions()
                ->with('child', 'subscriptionPlan')
                ->latest()
                ->latest('id')
                ->paginate(10)
                ->withQueryString();
            $gatewayStatuses = \App\Models\Subscription::where('user_id', $user->id)
                ->pluck('status', 'cashfree_subscription_id')
                ->all();
            $plans = \App\Models\SubscriptionPlan::where('is_active', true)
                ->get()
                ->sortBy(fn ($p) => [\App\Support\PlanAccess::rank($p->slug), (float) $p->monthly_price, $p->id])
                ->values();
            $rawChildId = $request->query('child_id');
            $selectedChildId = $rawChildId === 'new'
                ? 'new'
                : ($request->filled('child_id') ? $request->integer('child_id') : null);

            // Rule 5: find paid, holding subscriptions where the child still needs to answer the questionnaire.
            $pendingQuestionnaires = $subscriptions
                ->filter(function ($sub) {
                    if (! $sub->child) {
                        return false;
                    }
                    if (! in_array($sub->status, ['active', 'paused'], true) || $sub->payment_status !== 'paid') {
                        return false;
                    }
                    if ($sub->expires_at && $sub->expires_at->lte(now())) {
                        return false;
                    }

                    $assessment = $sub->child->assessments()->latest('id')->first();
                    $planSlug   = $sub->subscriptionPlan?->slug;

                    return \App\Support\PlanAccess::rank($planSlug) > \App\Support\PlanAccess::rank('basic')
                        && ! \App\Support\PlanAccess::assessmentCoversPlan($assessment?->model_level, $planSlug);
                })
                ->unique('child_id')
                ->map(fn ($sub) => [
                    'subscription' => $sub,
                    'url'          => route('frontend.nutrition.questionnaire.child', $sub->child_id)
                                      . '?plan=' . urlencode((string) $sub->subscriptionPlan?->slug),
                ])
                ->values();

            return view('frontend.account.subscriptions', compact('subscriptions', 'billingHistory', 'pendingQuestionnaires', 'gatewayStatuses', 'plans', 'children', 'selectedChildId'));
        })->name('subscription');
        Route::view('/returns', 'frontend.account.returns.show')->name('user-return');
        Route::get('/dashboard', [UserDashboardController::class, 'index'])->name('userdashboard');
        Route::get('/nutrition', [NutritionController::class, 'nutrition'])->name('nutrition.index');
        Route::get('/nutrition/child/{child}', [NutritionController::class, 'nutrition'])->whereNumber('child')->name('nutrition.child');
        Route::post('/nutrition/generate', [NutritionController::class, 'generate'])->name('nutrition.generate');
        Route::get('/nutrition-backup', [NutritionBackupController::class, 'nutritionBackup'])->name('nutrition.backup');
        Route::get('/supplement', [SupplementController::class, 'index'])->name('supplement');
        Route::get('/child-profile', [ChildProfileController::class, 'userPanelShow'])->name('child-profile');
        Route::get('/child-profile/create', [ChildProfileController::class, 'create'])->name('child-profile.create');
        Route::patch('/child-profile/{child}', [ChildProfileController::class, 'update'])->whereNumber('child')->name('child-profile.update');
        Route::get('/child-profile/{child}/export', [ChildProfileController::class, 'exportData'])->whereNumber('child')->middleware('throttle:10,1')->name('child-profile.export');
        Route::post('/child-profile/{child}/delete', [ChildProfileController::class, 'destroyData'])->whereNumber('child')->name('child-profile.delete');
        Route::get('/growth-signal', function (\Illuminate\Http\Request $request, \App\Services\Nutrition\NutritionPageService $nutritionPages) {
            $selection = $nutritionPages->resolveChildSelection((int) auth()->id(), $request->query('child_id'));
            $children = $selection['children'];
            $childPlanStatuses = $selection['statuses'];
            $child = $selection['child'] ?? $children->first();
            $plan = $child
                ? \App\Models\Nutrition\DietPlan::whereHas('assessment', fn ($q) => $q->where('child_id', $child->id))
                    ->where('status', 'active')
                    ->where('review_status', 'approved')
                    ->latest('id')
                    ->first()
                : null;

            return view('frontend.nutrition.growth-signal', compact('child', 'children', 'childPlanStatuses', 'plan'));
        })->middleware('diet.subscription')->name('growth-signal');
        Route::get('/check-in', [ChildCheckInController::class, 'create'])->name('check-in');
        Route::get('/wallet', [UserWalletController::class, 'index'])->name('wallet');
        Route::get('/support-tickets', [UserSupportTicketController::class, 'index'])->name('user.support-tickets');
        Route::get('/support-tickets/{ticket}', [UserSupportTicketController::class, 'show'])->name('user.support-tickets.show');
        Route::get('/reviews', [ProductReviewController::class, 'userIndex'])->name('user.reviews.index');
        Route::get('/invoices', [UserInvoiceController::class, 'index'])->name('user.invoices.index');
        Route::get('/product-subscriptions', [UserProductSubscriptionController::class, 'index'])->name('user.product-subscriptions.index');
        Route::get('/product-subscriptions/{subscription}', [UserProductSubscriptionController::class, 'show'])->name('user.product-subscriptions.show');
        Route::get('/returns/list', [UserReturnController::class, 'index'])->name('user.orders.returns.index');
        Route::get('/returns/{orderReturn}', [UserReturnController::class, 'show'])->whereNumber('orderReturn')->name('user.orders.returns.show');
        Route::get('/orders/{order}/detail', [UserOrderController::class, 'detailPage'])->name('user.orders.detail-page');
        Route::get('/orders/{order}/invoice-page', [UserInvoiceController::class, 'page'])->name('user.orders.invoice-page');
        Route::get('/assessment', [AssessmentController::class, 'index'])->name('user.assessment.index');
        Route::get('/assessment/history', [AssessmentController::class, 'history'])->name('user.assessment.history');
        Route::get('/assessment/compare', [AssessmentController::class, 'compare'])->name('user.assessment.compare');
        Route::get('/assessment/{attempt}/result', [AssessmentController::class, 'result'])->name('user.assessment.result');
        Route::get('/assessment/{attempt}/detail', [AssessmentController::class, 'detail'])->name('user.assessment.detail');
    });

    // Keep existing write, JSON, and download endpoints stable.
    Route::post('/personal-info', [UserProfileController::class, 'update'])->name('personal-info.update');
    Route::post('/personal-info/email/send-otp', [UserProfileController::class, 'sendEmailOtp'])
        ->middleware('throttle:otp-send')
        ->name('personal-info.email.send-otp');
    Route::post('/personal-info/email/verify-otp', [UserProfileController::class, 'verifyEmailOtp'])
        ->middleware('throttle:otp-verify')
        ->name('personal-info.email.verify-otp');
    Route::post('/personal-info/refund-payout', [UserProfileController::class, 'updateRefundPayout'])->name('personal-info.refund-payout.update');
    Route::post('/child-profile', [ChildProfileController::class, 'store'])->name('child-profile.store');
    Route::get('/diet-subscriptions/{subscription}/invoice-download', [DietSubscriptionInvoiceController::class, 'download'])->name('diet-subscriptions.invoice-download');
    Route::get('/user/orders/returns', fn () => redirect()->route('user.orders.returns.index'))->name('legacy.user.orders.returns');
    Route::get('/user/orders/{order}/detail', fn ($order) => redirect()->route('user.orders.detail-page', $order))->name('legacy.user.orders.detail-page');
    Route::get('/user/orders/{order}/invoice-page', fn ($order) => redirect()->route('user.orders.invoice-page', $order))->name('legacy.user.orders.invoice-page');
    Route::get('/support-tickets/{ticket}', fn ($ticket) => redirect()->route('user.support-tickets.show', $ticket))->name('legacy.user.support-tickets.show');
    Route::get('/user/orders', [UserOrderController::class, 'index'])->name('user.orders.index');
    Route::get('/user/orders/{order}', [UserOrderController::class, 'show'])->name('user.orders.show');
    Route::get('/user/orders/{order}/invoice', [UserInvoiceController::class, 'show'])->name('user.orders.invoice');
    Route::get('/user/orders/{order}/invoice-download', [UserInvoiceController::class, 'download'])->name('user.orders.invoice-download');
    Route::get('/user/credit-notes/{creditNote}/download', [UserInvoiceController::class, 'creditNote'])->name('user.credit-notes.download');
    Route::patch('/user/orders/{order}/cancel', [UserOrderController::class, 'cancel'])->name('user.orders.cancel');
    Route::post('/user/orders/{order}/returns', [UserReturnController::class, 'store'])->name('user.orders.returns.store');
    Route::post('/user/product-subscriptions/{subscription}/pause', [UserProductSubscriptionController::class, 'pause'])->name('user.product-subscriptions.pause');
    Route::post('/user/product-subscriptions/{subscription}/resume', [UserProductSubscriptionController::class, 'resume'])->name('user.product-subscriptions.resume');
    Route::post('/user/product-subscriptions/{subscription}/cancel', [UserProductSubscriptionController::class, 'cancel'])->name('user.product-subscriptions.cancel');
    Route::post('/user/product-subscriptions/{subscription}/sync', [UserProductSubscriptionController::class, 'sync'])->name('user.product-subscriptions.sync');
    Route::get('/user/product-subscriptions/{subscription}/renew', [UserProductSubscriptionController::class, 'renew'])->name('user.product-subscriptions.renew');
    Route::get('/user/product-subscriptions/{subscription}/statement-download', [UserProductSubscriptionController::class, 'statementDownload'])->name('user.product-subscriptions.statement');
    Route::post('/support-tickets', [UserSupportTicketController::class, 'store'])->name('user.support-tickets.store');
    Route::post('/support-tickets/{ticket}/reply', [UserSupportTicketController::class, 'reply'])->name('user.support-tickets.reply');
    Route::post('/product/{product}/reviews', [ProductReviewController::class, 'store'])->name('reviews.store');
    Route::post('/user/assessment', [AssessmentController::class, 'store'])->name('user.assessment.store');

    // Preserve bookmarks to the former menu URLs.
    foreach ([
        '/change-password' => 'change-password', '/order' => 'order', '/personal-info' => 'personal-info',
        '/my-coupons' => 'my-coupons', '/subscription' => 'subscription', '/user-return' => 'user-return',
        '/userdashboard' => 'userdashboard', '/nutrition' => 'nutrition.index', '/nutrition-backup' => 'nutrition.backup',
        '/supplement' => 'supplement', '/child-profile' => 'child-profile', '/child-profile/create' => 'child-profile.create',
        '/growth-signal' => 'growth-signal', '/check-in' => 'check-in', '/wallet' => 'wallet',
        '/support-tickets' => 'user.support-tickets', '/user/reviews' => 'user.reviews.index',
        '/user/invoices' => 'user.invoices.index',
        '/user/assessment' => 'user.assessment.index', '/user/assessment/history' => 'user.assessment.history',
        '/user/assessment/compare' => 'user.assessment.compare',
    ] as $legacyPath => $routeName) {
        Route::get($legacyPath, fn () => redirect()->route($routeName))
            ->name('legacy.'.trim(str_replace('/', '.', $legacyPath), '.'));
    }
    Route::get('/user/assessment/{attempt}/result', fn ($attempt) => redirect()->route('user.assessment.result', $attempt))->name('legacy.user.assessment.result');
    Route::get('/user/assessment/{attempt}/detail', fn ($attempt) => redirect()->route('user.assessment.detail', $attempt))->name('legacy.user.assessment.detail');
    Route::get('/nutrition/child/{child}', fn ($child) => redirect()->route('nutrition.child', $child))->whereNumber('child')->name('legacy.nutrition.child');
});
