<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\ExpertEndorsement;
use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\InventoryBatch;
use App\Models\NotificationTemplate;
use App\Models\Nutrition\QuestionnaireQuestion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductComboItem;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\SubscriptionPlan;
use App\Models\TaxRate;
use App\Models\User;
use App\Observers\OrderItemObserver;
use App\Observers\OrderObserver;
use App\Observers\RefundPaymentObserver;
use App\Services\Notifications\NotificationConfigService;
use App\Services\Payments\CashfreePaymentService;
use App\Support\StorefrontCache;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        Gate::before(function ($user, $ability) {
            if ($user instanceof User && $user->hasRole('Super Admin', 'admin')) {
                return true;
            }

            return null;
        });

        // Block destructive database commands (migrate:fresh, db:wipe, etc.)
        // unless explicitly allowed via ALLOW_DB_RESET=true in .env
        if (! app()->environment('testing') && ! filter_var(env('ALLOW_DB_RESET', false), FILTER_VALIDATE_BOOLEAN)) {
            DB::prohibitDestructiveCommands();
        }

        Order::observe(OrderObserver::class);
        OrderItem::observe(OrderItemObserver::class);
        Payment::observe(RefundPaymentObserver::class);

        try {
            app(NotificationConfigService::class)->applyRuntimeOverrides();
        } catch (\Throwable) {
        }

        if (! app()->environment('testing') && ! app()->runningInConsole() && config('services.cashfree.app_id')) {
            try {
                CashfreePaymentService::bootCheck();
            } catch (\Throwable $e) {
                Log::critical('Cashfree configuration error: '.$e->getMessage());
                if (config('app.debug')) {
                    throw $e;
                }
            }
        }

        RateLimiter::for('admin-login', function (Request $request) {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(10)->by('admin-login:ip:'.$request->ip()),
                Limit::perMinute(5)->by('admin-login:email:'.($email ?: $request->ip())),
            ];
        });

        RateLimiter::for('otp-send', function (Request $request) {
            $phone = preg_replace('/\D+/', '', (string) $request->input('phone'));
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(8)->by('otp-send:ip:'.$request->ip()),
                Limit::perMinute(3)->by('otp-send:target:'.($phone ?: ($email ?: $request->ip()))),
            ];
        });

        RateLimiter::for('otp-verify', function (Request $request) {
            $phone = preg_replace('/\D+/', '', (string) $request->input('phone'));
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(15)->by('otp-verify:ip:'.$request->ip()),
                Limit::perMinute(8)->by('otp-verify:target:'.($phone ?: ($email ?: $request->ip()))),
            ];
        });

        RateLimiter::for('form-submit', function (Request $request) {
            return Limit::perMinute(30)->by('form-submit:'.$request->ip());
        });

        RateLimiter::for('cart', function (Request $request) {
            return Limit::perMinute(240)->by('cart:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('checkout', function (Request $request) {
            return Limit::perMinute(120)->by('checkout:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('order-submit', function (Request $request) {
            return Limit::perMinute(12)->by('order-submit:'.($request->user()?->id ?: $request->ip()));
        });

        View::composer('components.head', function ($view) {
            $data = $view->getData();

            $siteName = Setting::get('site_name', 'NutriBuddy');
            $defaultDescription = Setting::get('meta_description', 'Your Health Partner Store');
            $defaultKeywords = Setting::get('meta_keywords', 'nutrition, wellness, health, supplements');

            $metaTitle = $data['meta_title'] ?? null;
            $metaDescription = $data['meta_description'] ?? $defaultDescription;
            $metaKeywords = $data['meta_keywords'] ?? $defaultKeywords;

            // Contextual SEO
            if (isset($data['product'])) {
                $p = $data['product'];
                $metaTitle = $p->meta_title ?: $p->name;
                $metaDescription = $p->meta_description ?: Str::limit(strip_tags($p->description), 160);
                $metaKeywords = $p->meta_keywords ?: $p->brand.', '.$p->name;
            } elseif (isset($data['category'])) {
                $c = $data['category'];
                $metaTitle = $c->meta_title ?: $c->name;
                $metaDescription = $c->meta_description ?: $c->description;
                $metaKeywords = $c->meta_keywords ?: $c->name;
            } elseif (isset($data['post'])) {
                $post = $data['post'];
                $metaTitle = $post->meta_title ?: $post->title;
                $metaDescription = $post->meta_description ?: $post->excerpt;
                $metaKeywords = $post->meta_keywords ?: '';
            }

            $view->with([
                'seoTitle' => $metaTitle ? "$metaTitle | $siteName" : $siteName,
                'seoDescription' => $metaDescription,
                'seoKeywords' => $metaKeywords,
            ]);
        });

        View::composer('components.navbar', function ($view) {
            $admin = auth('admin')->user();
            if (! $admin) {
                $view->with([
                    'navbarNotifications' => collect(),
                    'unreadNotificationsCount' => 0,
                ]);

                return;
            }

            $cached = Cache::remember(
                StorefrontCache::adminNavbarNotificationsKey((int) $admin->id),
                now()->addSeconds(30),
                fn (): array => [
                    'notifications' => $admin->notifications()->latest()->limit(5)->get(),
                    'unreadCount' => $admin->unreadNotifications()->count(),
                ]
            );

            $view->with([
                'navbarNotifications' => $cached['notifications'],
                'unreadNotificationsCount' => $cached['unreadCount'],
            ]);
        });

        DatabaseNotification::saved(function (DatabaseNotification $notification): void {
            if ($notification->notifiable_type === User::class && $notification->notifiable_id) {
                StorefrontCache::forgetAdminNavbarNotifications((int) $notification->notifiable_id);
            }
        });

        foreach ([Product::class, Category::class] as $catalogModel) {
            $catalogModel::saved(fn () => StorefrontCache::forgetCatalogAndHome());
            $catalogModel::deleted(fn () => StorefrontCache::forgetCatalogAndHome());
        }

        foreach ([ProductVariant::class, ProductComboItem::class, ProductSubscriptionPlan::class, Inventory::class, InventoryBatch::class, TaxRate::class] as $catalogPdpModel) {
            $catalogPdpModel::saved(function (): void {
                StorefrontCache::forgetCatalogMeta();
                StorefrontCache::forgetPdpStatic();
            });
            $catalogPdpModel::deleted(function (): void {
                StorefrontCache::forgetCatalogMeta();
                StorefrontCache::forgetPdpStatic();
            });
        }

        foreach ([ExpertEndorsement::class, Coupon::class] as $pdpModel) {
            $pdpModel::saved(fn () => StorefrontCache::forgetPdpStatic());
            $pdpModel::deleted(fn () => StorefrontCache::forgetPdpStatic());
        }

        NotificationTemplate::saved(fn () => StorefrontCache::forgetNotificationTemplates());
        NotificationTemplate::deleted(fn () => StorefrontCache::forgetNotificationTemplates());

        Queue::looping(function (): void {
            StorefrontCache::resetLocalSettingsMemory();
            app(NotificationConfigService::class)->applyRuntimeOverrides();
        });

        foreach ([Ingredient::class, SubscriptionPlan::class, QuestionnaireQuestion::class] as $homeModel) {
            $homeModel::saved(fn () => StorefrontCache::forgetHomePageData());
            $homeModel::deleted(fn () => StorefrontCache::forgetHomePageData());
        }
    }
}
