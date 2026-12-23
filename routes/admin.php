<?php

use App\Http\Controllers\Admin\Access\AccessControlController;
use App\Http\Controllers\Admin\Administration\PodcastLeadController as AdminPodcastLeadController;
use App\Http\Controllers\Admin\Assessment\AssessmentQuestionController;
use App\Http\Controllers\Admin\Assessment\AssessmentSectionController;
use App\Http\Controllers\Admin\Auth\TwoFactorController;
use App\Http\Controllers\Admin\Billing\InvoiceController;
use App\Http\Controllers\Admin\Content\BlogCategoryController as AdminBlogCategoryController;
use App\Http\Controllers\Admin\Content\BlogPostController as AdminBlogPostController;
use App\Http\Controllers\Admin\Content\BlogPostImageController;
use App\Http\Controllers\Admin\Content\ExpertEndorsementController;
use App\Http\Controllers\Admin\Content\ExpertThoughtController;
use App\Http\Controllers\Admin\Content\HomePopupController;
use App\Http\Controllers\Admin\Content\PodcastEpisodeController;
use App\Http\Controllers\Admin\Content\PodcastShortCategoryController;
use App\Http\Controllers\Admin\Content\PodcastShortController;
use App\Http\Controllers\Admin\Content\ReviewController;
use App\Http\Controllers\Admin\Content\VideoReviewController;
use App\Http\Controllers\Admin\CRM\ContactLeadController as AdminContactLeadController;
use App\Http\Controllers\Admin\CRM\CustomerController;
use App\Http\Controllers\Admin\Dashboard\DashboardController;
use App\Http\Controllers\Admin\Dashboard\DashboardExportController;
use App\Http\Controllers\Admin\Ecommerce\AttributeController as AdminAttributeController;
use App\Http\Controllers\Admin\Ecommerce\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\Ecommerce\ComboProductController;
use App\Http\Controllers\Admin\Ecommerce\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\Ecommerce\CouponReportController;
use App\Http\Controllers\Admin\Ecommerce\IngredientCategoryController as AdminIngredientCategoryController;
use App\Http\Controllers\Admin\Ecommerce\IngredientController as AdminIngredientController;
use App\Http\Controllers\Admin\Ecommerce\InventoryController as AdminInventoryController;
use App\Http\Controllers\Admin\Ecommerce\OrderAwbController;
use App\Http\Controllers\Admin\Ecommerce\OrderBatchAllocationController;
use App\Http\Controllers\Admin\Ecommerce\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\Ecommerce\OrderReturnController;
use App\Http\Controllers\Admin\Ecommerce\OrderShipmentController;
use App\Http\Controllers\Admin\Ecommerce\ProductController as AdminProductController;
use App\Http\Controllers\Admin\Ecommerce\ProductPreviewController;
use App\Http\Controllers\Admin\Ecommerce\ProductSubscriptionController as AdminProductSubscriptionController;
use App\Http\Controllers\Admin\Ecommerce\ProductVariantController as AdminProductVariantController;
use App\Http\Controllers\Admin\Ecommerce\RefundLogController;
use App\Http\Controllers\Admin\Ecommerce\TaxRateController as AdminTaxRateController;
use App\Http\Controllers\Admin\Marketing\LoyaltyController;
use App\Http\Controllers\Admin\Marketing\NewsletterSubscriberController as AdminNewsletterSubscriberController;
use App\Http\Controllers\Admin\Nutrition\DietRuleController;
use App\Http\Controllers\Admin\Nutrition\DietSubscriptionController;
use App\Http\Controllers\Admin\Nutrition\FoodController;
use App\Http\Controllers\Admin\Nutrition\NutritionistQueueController;
use App\Http\Controllers\Admin\Nutrition\NutritionLeadController;
use App\Http\Controllers\Admin\Nutrition\QuestionnaireAdminController;
use App\Http\Controllers\Admin\Nutrition\SubscriptionPlanController;
use App\Http\Controllers\Admin\Support\SupportTicketController as AdminSupportTicketController;
use App\Http\Controllers\Admin\System\AuditLogController;
use App\Http\Controllers\Admin\System\GeneralSettingController;
use App\Http\Controllers\Admin\System\NotificationController;
use App\Http\Controllers\Admin\System\NotificationTemplateController;
use App\Http\Controllers\Admin\System\SideSectionController;
use App\Http\Controllers\Frontend\Account\UserInvoiceController;
use App\Http\Controllers\Frontend\Nutrition\BloodReportController;
use Illuminate\Support\Facades\Route;

// ── Dashboard & Analytics ─────────────────────────────────────────────────────
// Every admin user can open /admin. Without dashboard permission the controller shows a basic page with no business figures.
Route::get('/admin', [DashboardController::class, 'index'])
    ->middleware('auth:admin')
    ->name('admin.index');

Route::middleware(['auth:admin', 'permission:view dashboard|manage dashboard,admin'])->controller(DashboardController::class)->group(function () {
    Route::middleware('permission:view analytics|manage analytics,admin')->group(function () {
        Route::get('/admin/analytics', 'analytics')->name('admin.analytics');
        Route::get('/admin/analytics/table/{table}', 'analyticsTable')->name('admin.analytics.table');
    });
});

Route::get('/admin/export', DashboardExportController::class)
    ->middleware(['auth:admin', 'permission:view dashboard|manage dashboard,admin'])
    ->name('admin.dashboard.export');

// ── Access Control (Users & Roles) ───────────────────────────────────────────
Route::middleware('auth:admin')->prefix('admin')->name('admin.')->group(function () {
    // Both users and roles are managed on the same index page. The user needs view access to either.
    Route::middleware('permission:view users|manage users|view roles|manage roles,admin')->group(function () {
        Route::get('access-control', [AccessControlController::class, 'index'])->name('access-control.index');
    });

    Route::middleware('permission:manage roles,admin')->group(function () {
        Route::post('access-control/roles', [AccessControlController::class, 'storeRole'])->name('access-control.roles.store');
        Route::put('access-control/roles/{role}', [AccessControlController::class, 'updateRole'])->name('access-control.roles.update');
        Route::delete('access-control/roles/{role}', [AccessControlController::class, 'destroyRole'])->name('access-control.roles.destroy');
    });

    Route::middleware('permission:manage users,admin')->group(function () {
        Route::post('access-control/users', [AccessControlController::class, 'storeUser'])->name('access-control.users.store');
        Route::put('access-control/users/{admin}', [AccessControlController::class, 'updateUser'])->name('access-control.users.update');
        Route::delete('access-control/users/{admin}', [AccessControlController::class, 'destroyUser'])->name('access-control.users.destroy');
    });
});

Route::middleware('auth:admin')->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('permission:view content|manage content,admin')->group(function () {
        Route::resource('podcasts', PodcastEpisodeController::class)->only(['index']);
        Route::resource('podcast-shorts', PodcastShortController::class)->only(['index']);
        Route::resource('podcast-short-categories', PodcastShortCategoryController::class)->only(['index']);
        Route::resource('expert-thoughts', ExpertThoughtController::class)->only(['index']);
        Route::resource('expert-endorsements', ExpertEndorsementController::class)->only(['index']);
        Route::get('home-popup', [HomePopupController::class, 'edit'])->name('home-popup.edit');
    });

    Route::middleware('permission:manage content,admin')->group(function () {
        Route::resource('podcasts', PodcastEpisodeController::class)->except(['index', 'show']);
        Route::resource('podcast-shorts', PodcastShortController::class)->except(['index', 'show']);
        Route::resource('podcast-short-categories', PodcastShortCategoryController::class)->except(['index', 'show']);
        Route::resource('expert-thoughts', ExpertThoughtController::class)->except(['index', 'show']);
        Route::put('expert-endorsements/settings', [ExpertEndorsementController::class, 'updateSettings'])->name('expert-endorsements.settings.update');
        Route::resource('expert-endorsements', ExpertEndorsementController::class)->except(['index', 'show']);
        Route::put('home-popup', [HomePopupController::class, 'update'])->name('home-popup.update');
    });
});

// ── Ecommerce Modules ────────────────────────────────────────────────────────
Route::prefix('admin/ecommerce')->name('admin.ecommerce.')->middleware('auth:admin')->group(function () {

    // Register static /create paths before resource {id} show paths.
    Route::middleware('permission:manage products,admin')->group(function () {
        Route::get('categories/create', [AdminCategoryController::class, 'create'])->name('categories.create');
        Route::get('attributes/create', [AdminAttributeController::class, 'create'])->name('attributes.create');
        Route::get('ingredient-categories/create', [AdminIngredientCategoryController::class, 'create'])->name('ingredient-categories.create');
        Route::get('products/create', [AdminProductController::class, 'create'])->name('products.create');
        Route::get('ingredients/create', [AdminIngredientController::class, 'create'])->name('ingredients.create');
        Route::get('variants/create', [AdminProductVariantController::class, 'create'])->name('variants.create');
        Route::get('tax-rates/create', [AdminTaxRateController::class, 'create'])->name('tax-rates.create');
    });
    Route::middleware('permission:manage diet chart,admin')->get('diet-plans/create', [SubscriptionPlanController::class, 'create'])->name('diet-plans.create');
    Route::middleware('permission:manage promotions,admin')->group(function () {
        Route::get('coupons/create', [AdminCouponController::class, 'create'])->name('coupons.create');
        Route::get('newsletter/create', [AdminNewsletterSubscriberController::class, 'create'])->name('newsletter.create');
        Route::get('contact-leads/create', [AdminContactLeadController::class, 'create'])->name('contact-leads.create');
    });
    Route::middleware('permission:manage content,admin')->group(function () {
        Route::get('blog-categories/create', [AdminBlogCategoryController::class, 'create'])->name('blog-categories.create');
        Route::get('blog-posts/create', [AdminBlogPostController::class, 'create'])->name('blog-posts.create');
    });
    Route::middleware('permission:manage customers,admin')->group(function () {
        Route::get('customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::get('support-tickets/create', [AdminSupportTicketController::class, 'create'])->name('support-tickets.create');
    });
    Route::middleware('permission:manage moderation,admin')->group(function () {
        Route::get('reviews/create', [ReviewController::class, 'create'])->name('reviews.create');
        Route::get('video-reviews/create', [VideoReviewController::class, 'create'])->name('video-reviews.create');
    });
    Route::middleware('permission:manage orders,admin')->group(function () {
        Route::get('order-returns/create', [OrderReturnController::class, 'create'])->name('order-returns.create');
        Route::get('invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
    });

    // -- Products Management --
    Route::middleware('permission:view products|manage products,admin')->group(function () {
        Route::get('products/{product}/preview', [ProductPreviewController::class, 'show'])->name('products.preview');
        Route::resource('categories', AdminCategoryController::class)->only(['index', 'show']);
        Route::resource('attributes', AdminAttributeController::class)->only(['index', 'show']);
        Route::resource('ingredient-categories', AdminIngredientCategoryController::class)->only(['index', 'show']);
        Route::get('products-trash', [AdminProductController::class, 'trash'])->name('products.trash');
        Route::get('combos', [ComboProductController::class, 'index'])->name('combos.index');
        Route::get('products/problem-solution', [AdminProductController::class, 'problemSolutionIndex'])->name('products.problem-solution.index');
        Route::resource('products', AdminProductController::class)->only(['index', 'show']);
        Route::resource('ingredients', AdminIngredientController::class)->only(['index', 'show']);
        Route::resource('variants', AdminProductVariantController::class)->only(['index', 'show']);
        Route::get('inventory', [AdminInventoryController::class, 'index'])->name('inventory.index');
        Route::get('inventory/masters/{manufacturingBatch}', [AdminInventoryController::class, 'showMasterBatch'])->name('inventory.masters.show');
        Route::get('inventory/batches/{batch}', [AdminInventoryController::class, 'showBatch'])->name('inventory.batches.show');
        Route::resource('tax-rates', AdminTaxRateController::class)->only(['index', 'show']);
    });

    Route::middleware('permission:manage products,admin')->group(function () {
        Route::resource('categories', AdminCategoryController::class)->except(['index', 'show']);
        Route::resource('attributes', AdminAttributeController::class)->except(['index', 'show']);
        Route::resource('ingredient-categories', AdminIngredientCategoryController::class)->except(['index', 'show']);

        Route::delete('products-trash/bulk-force-delete', [AdminProductController::class, 'bulkForceDestroy'])->name('products.bulk-force-destroy');
        Route::patch('products-trash/{product}/restore', [AdminProductController::class, 'restore'])->name('products.restore');
        Route::delete('products-trash/{product}/force-delete', [AdminProductController::class, 'forceDestroy'])->name('products.force-destroy');
        Route::get('combos/create', [ComboProductController::class, 'create'])->name('combos.create');
        Route::post('combos', [ComboProductController::class, 'store'])->name('combos.store');
        Route::get('combos/{product}/edit', [ComboProductController::class, 'edit'])->name('combos.edit');
        Route::put('combos/{product}', [ComboProductController::class, 'update'])->name('combos.update');
        Route::delete('combos/{product}', [ComboProductController::class, 'destroy'])->name('combos.destroy');
        Route::get('products/{product}/problem-solution', [AdminProductController::class, 'problemSolution'])->name('products.problem-solution.edit');
        Route::post('products/{product}/problem-solution', [AdminProductController::class, 'updateProblemSolution'])->name('products.problem-solution.update');
        Route::resource('products', AdminProductController::class)->except(['index', 'show']);
        Route::post('products/{product}/subscription-plans/sync', [AdminProductController::class, 'syncSubscriptionPlans'])->name('products.subscription-plans.sync');
        Route::patch('products/{product}/inventory', [AdminProductController::class, 'updateInventory'])->name('products.inventory.update');
        Route::delete('products/images/{image}', [AdminProductController::class, 'deleteImage'])->name('products.images.destroy');

        Route::resource('ingredients', AdminIngredientController::class)->except(['index', 'show']);
        Route::resource('variants', AdminProductVariantController::class)->except(['index', 'show']);
        Route::patch('variants/{variant}/inventory', [AdminProductVariantController::class, 'updateInventory'])->name('variants.inventory.update');
        Route::post('inventory/masters', [AdminInventoryController::class, 'storeMasterBatch'])->name('inventory.masters.store');
        Route::put('inventory/masters/{manufacturingBatch}', [AdminInventoryController::class, 'updateMasterBatch'])->name('inventory.masters.update');
        Route::patch('inventory/masters/{manufacturingBatch}/toggle', [AdminInventoryController::class, 'toggleMasterStatus'])->name('inventory.masters.toggle');
        Route::delete('inventory/masters/{manufacturingBatch}', [AdminInventoryController::class, 'destroyMasterBatch'])->name('inventory.masters.destroy');
        Route::post('inventory/batches', [AdminInventoryController::class, 'storeBatch'])->name('inventory.batches.store');
        Route::put('inventory/batches/{batch}', [AdminInventoryController::class, 'updateBatch'])->name('inventory.batches.update');
        Route::patch('inventory/batches/{batch}/toggle', [AdminInventoryController::class, 'toggleBatchStatus'])->name('inventory.batches.toggle');
        Route::delete('inventory/batches/{batch}', [AdminInventoryController::class, 'destroyBatch'])->name('inventory.batches.destroy');
        Route::resource('tax-rates', AdminTaxRateController::class)->except(['index', 'show']);
    });

    // -- Diet Chart --
    Route::middleware('permission:view diet chart|manage diet chart,admin')->group(function () {
        Route::resource('diet-plans', SubscriptionPlanController::class)->only(['index', 'show']);
    });

    Route::middleware('permission:manage diet chart,admin')->group(function () {
        Route::resource('diet-plans', SubscriptionPlanController::class)->except(['index', 'show']);
    });

    // -- Promotions --
    Route::middleware('permission:view promotions|manage promotions,admin')->group(function () {
        Route::get('coupons/customers/search', [AdminCouponController::class, 'searchCustomers'])->name('coupons.customers.search');
        Route::get('coupons/report', CouponReportController::class)->name('coupons.report');
        Route::resource('coupons', AdminCouponController::class)->only(['index', 'show']);
        Route::get('newsletter/export', [AdminNewsletterSubscriberController::class, 'export'])->name('newsletter.export');
        Route::resource('newsletter', AdminNewsletterSubscriberController::class)->only(['index', 'show']);
        Route::resource('contact-leads', AdminContactLeadController::class)->only(['index', 'show']);
    });

    Route::middleware('permission:manage promotions,admin')->group(function () {
        Route::resource('coupons', AdminCouponController::class)->except(['index', 'show']);
        Route::resource('newsletter', AdminNewsletterSubscriberController::class)->except(['index', 'show']);
        Route::resource('contact-leads', AdminContactLeadController::class)->except(['index', 'show']);
    });

    // -- Content Management --
    Route::middleware('permission:view content|manage content,admin')->group(function () {
        Route::resource('blog-categories', AdminBlogCategoryController::class)->only(['index', 'show']);
        Route::get('blog-posts-trash', [AdminBlogPostController::class, 'trash'])->name('blog-posts.trash');
        Route::resource('blog-posts', AdminBlogPostController::class)->only(['index', 'show']);
    });

    Route::middleware('permission:manage content,admin')->group(function () {
        Route::resource('blog-categories', AdminBlogCategoryController::class)->except(['index', 'show']);
        Route::delete('blog-posts-trash/bulk-force-delete', [AdminBlogPostController::class, 'bulkForceDestroy'])->name('blog-posts.bulk-force-destroy');
        Route::patch('blog-posts-trash/{blogPost}/restore', [AdminBlogPostController::class, 'restore'])->name('blog-posts.restore');
        Route::delete('blog-posts-trash/{blogPost}/force-delete', [AdminBlogPostController::class, 'forceDestroy'])->name('blog-posts.force-destroy');
        Route::post('blog-posts/bulk-destroy', [AdminBlogPostController::class, 'bulkForceDestroy'])->name('blog-posts.bulk-destroy');
        Route::post('blog-posts/upload-image', [BlogPostImageController::class, 'upload'])->name('blog-posts.upload-image');
        Route::resource('blog-posts', AdminBlogPostController::class)->except(['index', 'show']);
    });

    // -- Customers & Support --
    Route::middleware('permission:view customers|manage customers,admin')->group(function () {
        // IMPORTANT: This route must come BEFORE the resource route
        Route::get('customers/cities', [CustomerController::class, 'getCities'])->name('customers.cities');
        Route::resource('customers', CustomerController::class)->only(['index', 'show']);
        Route::resource('support-tickets', AdminSupportTicketController::class)->only(['index', 'show']);
    });

    Route::middleware('permission:manage customers,admin')->group(function () {
        Route::resource('customers', CustomerController::class)->except(['index', 'show']);
        Route::resource('support-tickets', AdminSupportTicketController::class)->except(['index', 'show']);
        Route::post('support-tickets/{support_ticket}/reply', [AdminSupportTicketController::class, 'reply'])->name('support-tickets.reply');
    });

    Route::middleware('permission:manage customers|manage loyalty,admin')->group(function () {
        Route::post('customers/{customer}/coins/adjust', [CustomerController::class, 'adjustCoins'])->name('customers.coins.adjust');
    });

    // -- Moderation --
    Route::middleware('permission:view moderation|manage moderation,admin')->group(function () {
        Route::resource('reviews', ReviewController::class)->only(['index', 'show']);
        Route::resource('video-reviews', VideoReviewController::class)->only(['index', 'show']);
    });

    Route::middleware('permission:manage moderation,admin')->group(function () {
        Route::post('reviews/{review}/reply', [ReviewController::class, 'reply'])->name('reviews.reply');
        Route::resource('reviews', ReviewController::class)->except(['index', 'show']);
        Route::resource('video-reviews', VideoReviewController::class)->except(['index', 'show']);
    });

    // -- Orders & Invoices --
    Route::middleware('permission:view orders|manage orders,admin')->group(function () {
        Route::get('orders/export', [AdminOrderController::class, 'export'])->name('orders.export');
        Route::get('orders', [AdminOrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
        Route::get('orders/{order}/invoice-download', [UserInvoiceController::class, 'download'])->name('orders.invoice-download');
        Route::get('credit-notes/{creditNote}/download', [UserInvoiceController::class, 'creditNote'])->name('credit-notes.download');
        Route::resource('order-returns', OrderReturnController::class)->only(['index', 'show']);
        Route::get('refund-logs', [RefundLogController::class, 'index'])->name('refund-logs.index');
        Route::get('invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');
        Route::resource('invoices', InvoiceController::class)->only(['index', 'show']);
        Route::get('product-subscriptions', [AdminProductSubscriptionController::class, 'index'])->name('product-subscriptions.index');
        Route::get('product-subscriptions/{productSubscription}', [AdminProductSubscriptionController::class, 'show'])->name('product-subscriptions.show');
    });

    Route::middleware('permission:manage orders,admin')->group(function () {
        Route::post('orders/{order}/shipping/push', [OrderShipmentController::class, 'push'])->name('orders.shipping.push');
        Route::post('orders/{order}/shipping/assign-awb', [OrderShipmentController::class, 'assignAwb'])->name('orders.shipping.assign-awb');
        Route::post('orders/{order}/shipping/pickup', [OrderShipmentController::class, 'pickup'])->name('orders.shipping.pickup');
        Route::post('orders/{order}/shipping/label', [OrderShipmentController::class, 'label'])->name('orders.shipping.label');
        Route::post('orders/{order}/shipping/track', [OrderShipmentController::class, 'track'])->name('orders.shipping.track');
        Route::post('orders/{order}/shipping/cancel', [OrderShipmentController::class, 'cancel'])->name('orders.shipping.cancel');
        Route::post('orders/{order}/shipping/ndr', [OrderShipmentController::class, 'ndr'])->name('orders.shipping.ndr');
        Route::patch('orders/{order}/status', [AdminOrderController::class, 'updateStatus'])->name('orders.update-status');
        Route::post('orders/{order}/refund', [AdminOrderController::class, 'processRefund'])->name('orders.refund');
        Route::post('refund-logs/payments/{payment}/retry', [RefundLogController::class, 'retry'])->name('refund-logs.retry');
        Route::post('refund-logs/payments/{payment}/sync', [RefundLogController::class, 'sync'])->name('refund-logs.sync');
        Route::post('refund-logs/{refundApiLog}/resolve', [RefundLogController::class, 'resolve'])->name('refund-logs.resolve');
        Route::put('orders/{order}/batches', [OrderBatchAllocationController::class, 'update'])->name('orders.batches.allocate');
        Route::put('orders/{order}/awb', [OrderAwbController::class, 'update'])->name('orders.awb.update');
        Route::post('order-returns/{orderReturn}/sync-refund', [OrderReturnController::class, 'syncRefund'])->name('order-returns.sync-refund');
        Route::post('order-returns/{orderReturn}/approve-override', [OrderReturnController::class, 'approveOverride'])->name('order-returns.approve-override');
        Route::resource('order-returns', OrderReturnController::class)->except(['index', 'show']);
        Route::resource('invoices', InvoiceController::class)->except(['index', 'show']); // typically invoices aren't edited but preserving existing routes
    });

    // -- Loyalty --
    Route::prefix('loyalty')->name('loyalty.')->group(function () {
        Route::middleware('permission:view loyalty|manage loyalty,admin')->group(function () {
            Route::get('/settings', [LoyaltyController::class, 'settings'])->name('settings');
            Route::get('/transactions', [LoyaltyController::class, 'transactions'])->name('transactions');
        });

        Route::middleware('permission:manage loyalty,admin')->group(function () {
            Route::post('/settings', [LoyaltyController::class, 'updateSettings'])->name('settings.update');
            Route::post('/unlock-pending', [LoyaltyController::class, 'unlockPending'])->name('unlock-pending');
            Route::post('/expire-due', [LoyaltyController::class, 'expireDue'])->name('expire-due');
            Route::post('/transactions/{transaction}/mature', [LoyaltyController::class, 'matureTransaction'])->name('transactions.mature');
            Route::post('/transactions/{transaction}/expire', [LoyaltyController::class, 'expireTransaction'])->name('transactions.expire');
        });
    });

    // -- Administration (Notifications, Settings, Side Section) --
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::middleware('permission:view administration|manage administration,admin')->group(function () {
            Route::get('/', [NotificationController::class, 'index'])->name('index');
        });
        Route::middleware('permission:manage administration,admin')->group(function () {
            Route::post('/{id}/read', [NotificationController::class, 'markAsRead'])->name('read');
            Route::post('/read-all', [NotificationController::class, 'markAllAsRead'])->name('read-all');
            Route::delete('/{id}', [NotificationController::class, 'destroy'])->name('destroy');
        });
    });

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::middleware('permission:view administration|manage administration,admin')->group(function () {
            Route::get('/general', [GeneralSettingController::class, 'index'])->name('general');
            Route::get('/invoice', [GeneralSettingController::class, 'invoiceSettings'])->name('invoice');
            Route::get('/payment-gateways', [GeneralSettingController::class, 'paymentGateways'])->name('payment-gateways');
            Route::get('/auth', [GeneralSettingController::class, 'authSettings'])->name('auth');
        });
        Route::middleware('permission:manage administration,admin')->group(function () {
            Route::post('/general', [GeneralSettingController::class, 'update'])->name('general.update');
            Route::post('/invoice', [GeneralSettingController::class, 'updateInvoiceSettings'])->name('invoice.update');
            Route::post('/payment-gateways', [GeneralSettingController::class, 'updatePaymentGateways'])->name('payment-gateways.update');
            Route::post('/auth', [GeneralSettingController::class, 'updateAuthSettings'])->name('auth.update');
        });
    });

    Route::middleware('permission:view administration|manage administration,admin')->group(function () {
        Route::get('side-section', [SideSectionController::class, 'index'])->name('side-section.index');
        Route::get('podcast-leads', [AdminPodcastLeadController::class, 'index'])->name('podcast-leads.index');
    });
    Route::middleware('permission:manage administration,admin')->group(function () {
        Route::post('side-section', [SideSectionController::class, 'update'])->name('side-section.update');
        Route::put('podcast-leads/{podcastLead}', [AdminPodcastLeadController::class, 'update'])->name('podcast-leads.update');
        Route::delete('podcast-leads/{podcastLead}', [AdminPodcastLeadController::class, 'destroy'])->name('podcast-leads.destroy');
    });
});

// ── Assessment / Quiz Management ─────────────────────────────────────────────
Route::prefix('admin/assessment')->name('admin.assessment.')->middleware('auth:admin')->group(function () {
    Route::middleware('permission:manage assessment questions,admin')->get('questions/create', [AssessmentQuestionController::class, 'create'])->name('questions.create');
    Route::middleware('permission:view assessment|manage assessment,admin')->group(function () {
        Route::resource('questions', AssessmentQuestionController::class)->only(['index', 'show']);
    });

    Route::middleware('permission:manage assessment,admin')->group(function () {
        Route::resource('questions', AssessmentQuestionController::class)->except(['index', 'show']);
        Route::patch('questions/{question}/toggle', [AssessmentQuestionController::class, 'toggleActive'])->name('questions.toggle');
        Route::post('questions/reorder', [AssessmentQuestionController::class, 'reorder'])->name('questions.reorder');
        Route::patch('sections/rename', [AssessmentSectionController::class, 'rename'])->name('sections.rename');
    });
});

// ── Pediatric Nutrition Management (Diet Chart) ────────────────────────────────
Route::prefix('admin/nutrition')->name('admin.nutrition.')->middleware('auth:admin')->group(function () {
    Route::middleware('permission:manage diet chart,admin')->group(function () {
        Route::get('questions/create', [QuestionnaireAdminController::class, 'create'])->name('questions.create');
        Route::get('diet-subscriptions/create', [DietSubscriptionController::class, 'create'])->name('diet-subscriptions.create');
    });
    Route::middleware('permission:view diet chart|manage diet chart,admin')->group(function () {
        Route::resource('questions', QuestionnaireAdminController::class)->only(['index', 'show']);
        Route::get('diet-subscriptions/data', [DietSubscriptionController::class, 'data'])->name('diet-subscriptions.data');
        Route::get('diet-subscriptions/{subscription}/export-child', [DietSubscriptionController::class, 'exportChildData'])->name('diet-subscriptions.export-child');
        Route::resource('diet-subscriptions', DietSubscriptionController::class)->only(['index', 'show']);
        Route::get('foods/data', [FoodController::class, 'data'])->name('foods.data');
        Route::get('foods', [FoodController::class, 'index'])->name('foods.index');
        Route::get('foods/{id}', [FoodController::class, 'show'])->whereNumber('id')->name('foods.show');
        Route::get('diet-rules', [DietRuleController::class, 'index'])->name('diet-rules.index');
    });
    Route::middleware('permission:manage diet chart,admin')->group(function () {
        Route::resource('questions', QuestionnaireAdminController::class)->except(['index', 'show', 'destroy']);
        Route::post('diet-subscriptions/{subscription}/pause', [DietSubscriptionController::class, 'pause'])->name('diet-subscriptions.pause');
        Route::post('diet-subscriptions/{subscription}/resume', [DietSubscriptionController::class, 'resume'])->name('diet-subscriptions.resume');
        Route::post('diet-subscriptions/{subscription}/cancel', [DietSubscriptionController::class, 'cancel'])->name('diet-subscriptions.cancel');
        Route::post('diet-subscriptions/{subscription}/sync', [DietSubscriptionController::class, 'syncStatus'])->name('diet-subscriptions.sync');
        Route::post('diet-subscriptions/{subscription}/delete-child', [DietSubscriptionController::class, 'destroyChildData'])->name('diet-subscriptions.delete-child');
        Route::resource('diet-subscriptions', DietSubscriptionController::class)->except(['index', 'show']);
        Route::get('leads', [NutritionLeadController::class, 'index'])->name('leads.index');
        Route::get('leads/data', [NutritionLeadController::class, 'data'])->name('leads.data');
        Route::delete('foods/{food}', [FoodController::class, 'destroy'])->name('foods.destroy');
        Route::post('foods/bulk-upload', [FoodController::class, 'bulkUploadStore'])->name('foods.bulk-upload.store'); // ← NEW
        Route::patch('leads/{lead}/assign', [NutritionLeadController::class, 'assign'])->name('leads.assign');
        Route::patch('leads/bulk-assign', [NutritionLeadController::class, 'bulkAssign'])->name('leads.bulk-assign');

        Route::get('my-leads', [NutritionistQueueController::class, 'index'])->name('lead-queue.index');
        Route::get('my-leads/data', [NutritionistQueueController::class, 'data'])->name('lead-queue.data');
        Route::get('my-leads/products-search', [NutritionistQueueController::class, 'searchProducts'])->name('lead-queue.products-search');
        Route::get('my-leads/{lead}', [NutritionistQueueController::class, 'show'])->name('lead-queue.show');
        Route::post('my-leads/{lead}/generate', [NutritionistQueueController::class, 'generate'])->name('lead-queue.generate');
        Route::patch('my-leads/{lead}/diet-plans/{dietPlan}', [NutritionistQueueController::class, 'update'])->name('lead-queue.update');
        Route::patch('my-leads/{lead}/diet-plans/{dietPlan}/products', [NutritionistQueueController::class, 'updateProducts'])->name('lead-queue.products');
        Route::patch('my-leads/{lead}/diet-plans/{dietPlan}/approve', [NutritionistQueueController::class, 'approve'])->name('lead-queue.approve');
        // C7-FIX-2: blood report download for the admin/nutritionist reviewer.
        Route::get('blood-report/{assessment}/download', [BloodReportController::class, 'downloadForAdmin'])
            ->whereNumber('assessment')
            ->name('blood-report.download');
    });

});

// -- Audit log (point 28) ------------------------------------------------------
Route::middleware(['auth:admin', 'permission:view audit log,admin'])
    ->prefix('admin/system')
    ->name('admin.system.')
    ->group(function () {
        Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
        Route::get('audit-log/diet-access', [AuditLogController::class, 'dietAccessLogs'])->name('audit-log.diet-access');
    });

// -- Admin 2FA: setup and login challenge (point 28) ---------------------------
Route::middleware('auth:admin')->prefix('admin/2fa')->name('admin.2fa.')->group(function () {
    Route::get('setup', [TwoFactorController::class, 'setup'])->name('setup');
    Route::post('enable', [TwoFactorController::class, 'enable'])->name('enable');
    Route::post('confirm', [TwoFactorController::class, 'confirm'])->name('confirm');
    Route::post('disable', [TwoFactorController::class, 'disable'])->name('disable');
    Route::get('challenge', [TwoFactorController::class, 'challenge'])->name('challenge');
    Route::post('verify', [TwoFactorController::class, 'verify'])
        ->middleware('throttle:admin-login')
        ->name('verify');
});
// -- Customer notification templates (point 26) --------------------------------
Route::middleware(['auth:admin', 'permission:manage administration,admin'])
    ->prefix('admin/system')
    ->name('admin.system.')
    ->group(function () {
        Route::get('notification-templates', [NotificationTemplateController::class, 'index'])->name('notification-templates.index');
        Route::put('notification-templates/smtp-settings', [NotificationTemplateController::class, 'updateSmtpSettings'])->name('notification-templates.smtp.update');
        Route::put('notification-templates/whatsapp-settings', [NotificationTemplateController::class, 'updateWhatsappSettings'])->name('notification-templates.whatsapp.update');
        Route::put('notification-templates/aisensy-campaigns', [NotificationTemplateController::class, 'updateCampaigns'])->name('notification-templates.campaigns.update');
        Route::put('notification-templates/lifecycle-whatsapp/{campaign}', [NotificationTemplateController::class, 'updateLifecycleCampaign'])->name('notification-templates.lifecycle.update');
        Route::post('notification-templates/test-email', [NotificationTemplateController::class, 'sendTestEmail'])->name('notification-templates.test-email');
        Route::post('notification-templates/test-whatsapp', [NotificationTemplateController::class, 'sendTestWhatsapp'])->name('notification-templates.test-whatsapp');
        Route::get('notification-templates/preview-mail/{key}', [NotificationTemplateController::class, 'previewSystemMail'])->name('notification-templates.preview-mail');
        Route::put('notification-templates/{template}', [NotificationTemplateController::class, 'update'])->name('notification-templates.update');
    });
