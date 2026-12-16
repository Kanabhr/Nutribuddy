<?php

namespace App\Http\Controllers\Admin\System;

use App\Http\Controllers\Controller;
use App\Mail\DietChartApprovedCustomerMail;
use App\Mail\DietSubscriptionActivatedCustomerMail;
use App\Mail\DietSubscriptionCancelledCustomerMail;
use App\Mail\DietSubscriptionExpiringCustomerMail;
use App\Mail\DietSubscriptionPaymentFailedMail;
use App\Mail\DietSubscriptionRenewalSuccessMail;
use App\Mail\LowStockAlertMail;
use App\Mail\OrderNotificationMail;
use App\Mail\OrderPlacedAdminMail;
use App\Mail\OrderPlacedCustomerMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Mail\OrderStockConflictRefundMail;
use App\Mail\ProductSubscriptionActivatedMail;
use App\Mail\ProductSubscriptionPaymentFailedMail;
use App\Mail\ProductSubscriptionStatusMail;
use App\Mail\ReturnRequestCustomerMail;
use App\Mail\ReturnStatusUpdatedMail;
use App\Mail\WelcomeCustomerMail;
use App\Models\CheckoutIntent;
use App\Models\DietSubscription;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\Nutrition\Child;
use App\Models\Nutrition\DietPlan;
use App\Models\NutritionLead;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\WhatsappCampaignTemplate;
use App\Services\Notifications\AiSensyService;
use App\Services\Notifications\NotificationConfigService;
use App\Support\NotificationEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class NotificationTemplateController extends Controller
{
    public function index(NotificationConfigService $configService): View
    {
        $pendingJobs = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
        $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $templates = NotificationTemplate::all()->groupBy('event')->map->keyBy('channel');
        $lifecycleRows = Schema::hasTable('whatsapp_campaign_templates')
            ? WhatsappCampaignTemplate::query()->orderBy('id')->get()
            : collect();
        $lifecycleCampaigns = $lifecycleRows->groupBy('group_name');

        return view('admin.system.notification-templates.index', [
            'events' => NotificationEvents::all(),
            'templates' => $templates,
            'placeholders' => NotificationEvents::placeholders(),
            'sampleValues' => $this->orderTemplateSampleValues(),
            'logs' => NotificationLog::with('order:id,order_number')->latest('id')->limit(40)->get(),
            'lifecycleCampaigns' => $lifecycleCampaigns,
            'lifecycleLabels' => $lifecycleRows->pluck('label', 'event')->all(),
            'channelSettings' => $configService->viewConfig(),
            'definedSystemMails' => $this->definedSystemMailsCatalog(),
            'directCampaigns' => [
                AiSensyService::SETTING_OTP_CAMPAIGN => (string) Setting::get(AiSensyService::SETTING_OTP_CAMPAIGN, ''),
                AiSensyService::SETTING_ORDER_PAID_CAMPAIGN => (string) Setting::get(AiSensyService::SETTING_ORDER_PAID_CAMPAIGN, ''),
            ],
            'queueHealth' => [
                'pending_jobs' => $pendingJobs,
                'failed_jobs' => $failedJobs,
                'queue_connection' => (string) config('queue.default'),
                'cache_store' => (string) config('cache.default'),
                'mail_mailer' => (string) config('mail.default'),
                'aisensy_ready' => (bool) config('services.aisensy.enabled', true) && filled(config('services.aisensy.api_key')),
                'active_email_count' => NotificationTemplate::where('channel', 'email')->where('enabled', true)->count(),
                'active_whatsapp_count' => NotificationTemplate::where('channel', 'whatsapp')->where('enabled', true)->count()
                    + $lifecycleRows->where('enabled', true)->count(),
            ],
        ]);
    }

    public function updateSmtpSettings(Request $request, NotificationConfigService $configService): RedirectResponse
    {
        $data = $request->validate([
            'mail_mailer' => ['required', 'in:smtp,log,sendmail,failover'],
            'mail_host' => ['nullable', 'string', 'max:255'],
            'mail_port' => ['nullable', 'integer', 'between:1,65535'],
            'mail_encryption' => ['nullable', 'in:tls,ssl,none'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'clear_mail_password' => ['nullable', 'boolean'],
            'mail_from_address' => ['required', 'email', 'max:190'],
            'mail_from_name' => ['required', 'string', 'max:120'],
        ]);

        if ($data['mail_mailer'] === 'smtp' && blank($data['mail_host'])) {
            return back()->withErrors(['mail_host' => 'SMTP host is required when mailer is set to SMTP.'])->withInput();
        }

        Setting::set('mail_mailer', $data['mail_mailer'], 'notifications');
        Setting::set('mail_host', trim((string) ($data['mail_host'] ?? '')), 'notifications');
        Setting::set('mail_port', (string) ($data['mail_port'] ?? '587'), 'notifications');
        Setting::set('mail_encryption', $data['mail_encryption'] ?? 'tls', 'notifications');
        Setting::set('mail_username', trim((string) ($data['mail_username'] ?? '')), 'notifications');
        Setting::set('mail_from_address', trim($data['mail_from_address']), 'notifications');
        Setting::set('mail_from_name', trim($data['mail_from_name']), 'notifications');

        if ($request->boolean('clear_mail_password')) {
            $configService->clearSecret('mail_password');
        } elseif (filled($data['mail_password'] ?? null)) {
            $configService->saveSecret('mail_password', $data['mail_password']);
        }

        $configService->applyRuntimeOverrides();

        return back()->with('success', 'SMTP & Email delivery settings updated securely.')->withFragment('tab-settings');
    }

    public function updateWhatsappSettings(Request $request, NotificationConfigService $configService): RedirectResponse
    {
        $data = $request->validate([
            'aisensy_enabled' => ['nullable', 'boolean'],
            'aisensy_endpoint' => ['required', 'url', 'max:255'],
            'aisensy_api_key' => ['nullable', 'string', 'max:500'],
            'clear_aisensy_api_key' => ['nullable', 'boolean'],
            'aisensy_webhook_secret' => ['nullable', 'string', 'max:255'],
            'clear_aisensy_webhook_secret' => ['nullable', 'boolean'],
            'aisensy_otp_campaign' => ['nullable', 'string', 'max:100'],
            'aisensy_order_paid_campaign' => ['nullable', 'string', 'max:100'],
        ]);

        Setting::set('aisensy_enabled', $request->boolean('aisensy_enabled') ? '1' : '0', 'notifications');
        Setting::set('aisensy_endpoint', trim($data['aisensy_endpoint']), 'notifications');
        Setting::set(
            AiSensyService::SETTING_OTP_CAMPAIGN,
            trim((string) ($data['aisensy_otp_campaign'] ?? '')),
            'notifications'
        );

        if ($request->has('aisensy_order_paid_campaign')) {
            Setting::set(
                AiSensyService::SETTING_ORDER_PAID_CAMPAIGN,
                trim((string) ($data['aisensy_order_paid_campaign'] ?? '')),
                'notifications'
            );
        }

        if ($request->boolean('clear_aisensy_api_key')) {
            $configService->clearSecret('aisensy_api_key');
        } elseif (filled($data['aisensy_api_key'] ?? null)) {
            $configService->saveSecret('aisensy_api_key', $data['aisensy_api_key']);
        }

        if ($request->boolean('clear_aisensy_webhook_secret')) {
            $configService->clearSecret('aisensy_webhook_secret');
        } elseif (filled($data['aisensy_webhook_secret'] ?? null)) {
            $configService->saveSecret('aisensy_webhook_secret', $data['aisensy_webhook_secret']);
        }

        $configService->applyRuntimeOverrides();

        return back()->with('success', 'AiSensy WhatsApp API credentials & settings updated cleanly.')->withFragment('tab-settings');
    }

    public function updateLifecycleCampaign(Request $request, WhatsappCampaignTemplate $campaign): RedirectResponse
    {
        $enabled = $request->boolean('enabled');
        $data = $request->validate([
            'campaign_name' => ['nullable', 'string', 'max:100'],
        ]);

        $campaignName = trim((string) ($data['campaign_name'] ?? ''));
        if ($enabled && $campaignName === '') {
            return back()->withErrors(['campaign_name' => 'Enter the AiSensy campaign name before enabling this lifecycle notification.'])->withInput();
        }

        $campaign->enabled = $enabled;
        $campaign->campaign_name = $campaignName !== '' ? $campaignName : null;
        $campaign->updated_by = $request->user('admin')?->id;
        $campaign->save();

        return back()->with('success', "Lifecycle WhatsApp template '{$campaign->label}' saved.");
    }

    public function sendTestEmail(Request $request, NotificationConfigService $configService): RedirectResponse
    {
        $configService->applyRuntimeOverrides();

        $data = $request->validate([
            'recipient_email' => ['required', 'email', 'max:190'],
            'subject' => ['nullable', 'string', 'max:160'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $subject = trim((string) ($data['subject'] ?? '')) ?: 'NutriBuddy SMTP Test Email';
        $message = trim((string) ($data['message'] ?? '')) ?: 'This is a live test email from NutriBuddy Notification Diagnostics confirming SMTP delivery is working properly.';
        $html = '<div style="font-family:Arial,sans-serif;font-size:15px;line-height:1.6;color:#222">'.nl2br(e($message)).'</div>';

        try {
            Mail::to($data['recipient_email'])->send(new OrderNotificationMail($subject, $html));

            return back()->with('success', 'Test email dispatched cleanly to '.$data['recipient_email'].'.')->withFragment('tab-settings');
        } catch (\Throwable $e) {
            return back()->with('error', 'Test email failed: '.$e->getMessage())->withFragment('tab-settings');
        }
    }

    public function sendTestWhatsapp(Request $request, AiSensyService $aiSensy, NotificationConfigService $configService): RedirectResponse
    {
        $configService->applyRuntimeOverrides();

        $data = $request->validate([
            'recipient_phone' => ['required', 'regex:/^\d{10,12}$/'],
            'campaign_name' => ['required', 'string', 'max:100'],
            'sample_params' => ['nullable', 'string', 'max:500'],
        ]);

        $params = array_values(array_filter(
            array_map('trim', explode(',', (string) ($data['sample_params'] ?? ''))),
            fn (string $v): bool => $v !== ''
        ));

        $ok = $aiSensy->sendGenericCampaign(
            phone: (string) $data['recipient_phone'],
            userName: 'Test Admin',
            campaignName: (string) $data['campaign_name'],
            templateParams: $params,
            tags: ['admin_diagnostic_test'],
            attributes: ['source' => 'admin_test'],
        );

        if ($ok) {
            return back()->with('success', 'Test AiSensy campaign delivered to '.$data['recipient_phone'].'.')->withFragment('tab-settings');
        }

        return back()->with('error', 'Test AiSensy failed: '.($aiSensy->lastError() ?: 'Check AISENSY_ENABLED and AISENSY_API_KEY configuration.'))->withFragment('tab-settings');
    }

    public function updateCampaigns(Request $request): RedirectResponse
    {
        $data = $request->validate([
            AiSensyService::SETTING_OTP_CAMPAIGN => ['nullable', 'string', 'max:100'],
            AiSensyService::SETTING_ORDER_PAID_CAMPAIGN => ['nullable', 'string', 'max:100'],
        ]);

        Setting::set(
            AiSensyService::SETTING_OTP_CAMPAIGN,
            trim((string) ($data[AiSensyService::SETTING_OTP_CAMPAIGN] ?? '')),
            'notifications'
        );
        Setting::set(
            AiSensyService::SETTING_ORDER_PAID_CAMPAIGN,
            trim((string) ($data[AiSensyService::SETTING_ORDER_PAID_CAMPAIGN] ?? '')),
            'notifications'
        );

        return back()->with('success', 'WhatsApp campaigns saved.');
    }

    public function update(Request $request, NotificationTemplate $template): RedirectResponse
    {
        $enabled = $request->boolean('enabled');

        if ($template->channel === 'email') {
            if ($request->has('subject') || $request->has('body')) {
                $data = $request->validate([
                    'subject' => ['required', 'string', 'max:200'],
                    'body' => ['required', 'string', 'max:5000'],
                ]);
                $template->fill($data);
            }
        } else {
            $data = $request->validate([
                'whatsapp_campaign' => ['nullable', 'string', 'max:100'],
                'whatsapp_params' => ['nullable', 'string', 'max:255'],
            ]);

            $campaign = trim((string) ($data['whatsapp_campaign'] ?? ''));

            if ($request->has('whatsapp_params')) {
                $params = array_values(array_filter(array_map('trim', explode(',', (string) ($data['whatsapp_params'] ?? '')))));
                $unknown = array_diff($params, array_keys(NotificationEvents::placeholders()));
                if ($unknown) {
                    return back()->withErrors(['whatsapp_params' => 'Unknown value(s): '.implode(', ', $unknown).'. Use the names listed on this page.'])->withInput();
                }
                $template->whatsapp_params = $params;
            }

            if ($enabled && $campaign === '') {
                return back()->withErrors(['whatsapp_campaign' => 'Enter the AiSensy campaign name before switching WhatsApp on.'])->withInput();
            }

            $template->whatsapp_campaign = $campaign !== '' ? $campaign : null;
        }

        $template->enabled = $enabled;
        $template->updated_by = $request->user('admin')?->id;
        $template->save();

        return back()->with('success', 'Template saved.');
    }

    /** Renders a safe in-memory preview HTML of any defined system Mailable for the Admin Catalog modal. */
    public function previewSystemMail(string $key): JsonResponse
    {
        $user = (new User(['name' => 'Asha Sharma', 'email' => 'asha@example.com', 'phone' => '9876543210']))
            ->forceFill(['id' => 1]);
        $product = (new Product([
            'name' => 'NutriBuddy Brain Booster Gummies',
            'slug' => 'brain-booster-gummies',
            'sku' => 'NB-BBG-30',
        ]))->forceFill(['id' => 1]);
        $variant = (new ProductVariant([
            'name' => 'Red Grape / 30 Gummies',
            'sku' => 'NB-BBG-30',
            'price' => 599,
        ]))->forceFill(['id' => 1]);

        $order = (new Order([
            'order_number' => 'ORD-2026-1042',
            'customer_name' => 'Asha Sharma',
            'customer_email' => 'asha@example.com',
            'customer_phone' => '9876543210',
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'status' => 'shipped',
            'fulfillment_status' => 'shipped',
            'awb_code' => 'SR987654321IN',
            'subtotal' => 599.00,
            'discount_total' => 50.00,
            'coin_discount' => 25.00,
            'coins_redeemed' => 25,
            'tax_total' => 26.20,
            'shipping_total' => 0.00,
            'cod_fee' => 0.00,
            'grand_total' => 550.20,
            'shipping_address' => '101 Wellness Enclave',
            'shipping_city' => 'Ahmedabad',
            'shipping_state' => 'Gujarat',
            'shipping_postal_code' => '380009',
            'placed_at' => now(),
        ]))->forceFill(['id' => 1]);

        $orderItem = (new OrderItem([
            'product_name' => 'NutriBuddy Brain Booster Gummies',
            'quantity' => 1,
            'unit_price' => 599.00,
            'line_total' => 599.00,
            'item_snapshot' => ['variant_name' => 'Red Grape / 30 Gummies'],
        ]))->forceFill(['id' => 1]);
        $orderItem->setRelation('productVariant', $variant);
        $order->setRelation('items', collect([$orderItem]));

        $orderReturn = (new OrderReturn([
            'return_number' => 'RET-2026-089',
            'status' => 'refund_processed',
            'reason' => 'wrong_item',
            'customer_comment' => 'Received mango flavour instead of red grape.',
            'admin_note' => 'Approved — pickup completed & full refund queued via Cashfree.',
            'refund_amount' => 550.20,
        ]))->forceFill(['id' => 1]);
        $orderReturn->setRelation('order', $order);

        $productSub = (new ProductSubscription([
            'subscription_ref' => 'PSUB_ABC123',
            'status' => 'ACTIVE',
            'cycles_completed' => 1,
            'max_cycles' => 3,
            'month_1_price' => 500.00,
            'recurring_price' => 500.00,
            'next_billing_at' => now()->addMonth(),
        ]))->forceFill(['id' => 1]);
        $productSub->setRelation('user', $user);
        $productSub->setRelation('product', $product);
        $productSub->setRelation('variant', $variant);

        $plan = (new SubscriptionPlan([
            'name' => 'NutriBuddy Pro Plus',
            'slug' => 'pro-plus',
            'price' => 1499.00,
        ]))->forceFill(['id' => 1]);
        $child = (new Child(['name' => 'Aarav', 'sex' => 'boy', 'dob' => now()->subYears(4)]))->forceFill(['id' => 1]);
        $dietSub = (new DietSubscription([
            'model' => 'NutriBuddy Pro Plus',
            'status' => 'active',
            'starts_at' => now()->subDays(27),
            'expires_at' => now()->addDays(3),
        ]))->forceFill(['id' => 1]);
        $dietSub->setRelation('user', $user);
        $dietSub->setRelation('subscriptionPlan', $plan);
        $dietSub->setRelation('child', $child);

        $lead = (new NutritionLead(['status' => 'approved']))->forceFill(['id' => 1]);
        $lead->setRelation('customer', $user);
        $lead->setRelation('child', $child);
        $dietPlan = (new DietPlan(['title' => 'Month 1 Personalized Plan']))->forceFill(['id' => 1]);

        $intent = (new CheckoutIntent([
            'uuid' => (string) Str::uuid(),
            'gateway_order_ref' => 'CF-ORD-88291',
            'amount' => 550.20,
        ]))->forceFill(['id' => 1]);
        $intent->setRelation('user', $user);
        $refundPayment = (new Payment([
            'provider' => 'cashfree',
            'amount' => 550.20,
        ]))->forceFill(['id' => 1]);

        $mailable = match ($key) {
            'welcome_google' => new WelcomeCustomerMail($user),
            'order_placed_customer' => new OrderPlacedCustomerMail($order),
            'order_placed_admin' => new OrderPlacedAdminMail($order),
            'order_status_updated' => new OrderStatusUpdatedMail($order),
            'stock_conflict_refund' => new OrderStockConflictRefundMail($intent, $refundPayment),
            'return_requested' => new ReturnRequestCustomerMail($orderReturn),
            'return_status_updated' => new ReturnStatusUpdatedMail($orderReturn),
            'product_sub_activated' => new ProductSubscriptionActivatedMail($productSub),
            'product_sub_payment_failed' => new ProductSubscriptionPaymentFailedMail($productSub, 'AutoPay bank mandate limit exceeded'),
            'product_sub_status' => new ProductSubscriptionStatusMail($productSub, 'PAUSED'),
            'diet_activated' => new DietSubscriptionActivatedCustomerMail($dietSub),
            'diet_chart_approved' => new DietChartApprovedCustomerMail($lead, $dietPlan),
            'diet_renewal_success' => new DietSubscriptionRenewalSuccessMail($dietSub, 1499.00),
            'diet_payment_failed' => new DietSubscriptionPaymentFailedMail($dietSub, 'Bank declined AutoPay request'),
            'diet_cancelled' => new DietSubscriptionCancelledCustomerMail($dietSub),
            'diet_expiring' => new DietSubscriptionExpiringCustomerMail($dietSub, 3),
            'low_stock_admin' => new LowStockAlertMail($product, 3, 5, 'Red Grape / 30 Gummies', 'NB-BBG-30'),
            default => abort(404),
        };

        return response()->json([
            'subject' => (string) ($mailable->envelope()->subject ?? 'NutriBuddy Email'),
            'html' => $mailable->render(),
        ]);
    }

    /** @return array<string, string> */
    private function orderTemplateSampleValues(): array
    {
        return [
            '{customer_name}' => 'Asha Sharma',
            '{order_number}' => 'ORD-2026-1042',
            '{order_total}' => 'Rs. 550.20',
            '{order_date}' => now()->format('d M Y'),
            '{order_link}' => url('/user/orders/1042'),
            '{awb}' => 'SR987654321IN',
            '{tracking_line}' => 'Tracking number (AWB): SR987654321IN',
            '{refund_amount}' => 'Rs. 350.00',
        ];
    }

    /** @return array<string, array<int, array<string, string>>> */
    private function definedSystemMailsCatalog(): array
    {
        return [
            'Authentication' => [
                [
                    'key' => 'welcome_google',
                    'name' => 'Google Signup Welcome Email',
                    'audience' => 'Customer',
                    'trigger' => 'Created automatically when a new customer signs up via Google OAuth',
                    'subject' => 'A warm welcome from NutriBuddy — Stronger. Smarter. Healthier.',
                    'summary' => '3-step onboarding guide (Free Pediatric Assessment, Clean-Label Nutrition, NutriBuddy Dashboard).',
                ],
            ],
            'E-Commerce Orders & Stock Recovery' => [
                [
                    'key' => 'order_placed_customer',
                    'name' => 'Order Confirmation Receipt',
                    'audience' => 'Customer',
                    'trigger' => 'Queued on Checkout placement (COD / Prepaid Paid) & AutoPay cycle orders',
                    'subject' => 'Your Nutribuddy order is placed - ORD-2026-1042',
                    'summary' => 'Itemized invoice breakdown, coupon/coin savings, GST/grand total, and Track Order button.',
                ],
                [
                    'key' => 'order_placed_admin',
                    'name' => 'New Order Admin Alert',
                    'audience' => 'Admin',
                    'trigger' => 'Queued for active Admin emails on storefront checkout & AutoPay cycle renewals',
                    'subject' => 'Admin Alert: New Order #ORD-2026-1042 Received',
                    'summary' => 'Customer phone/email, payment method/status, shipping city/state, items & Admin link.',
                ],
                [
                    'key' => 'order_status_updated',
                    'name' => 'Generic Order Status Fallback',
                    'audience' => 'Customer',
                    'trigger' => 'Used automatically when an Order status template above is disabled',
                    'subject' => 'Order shipped - ORD-2026-1042',
                    'summary' => 'Color-coded status badge, payment/fulfillment summary, and AWB tracking link.',
                ],
                [
                    'key' => 'stock_conflict_refund',
                    'name' => 'Stock Conflict Automatic Refund',
                    'audience' => 'Customer',
                    'trigger' => 'Queued immediately if last unit sold out while online payment settled',
                    'subject' => 'Automatic Refund Initiated — Item Sold Out (Ref: CF-ORD-88291)',
                    'summary' => 'Explains concurrent sell-out and confirms automatic full refund initiation (3–5 business days).',
                ],
            ],
            'Returns & Refunds' => [
                [
                    'key' => 'return_requested',
                    'name' => 'Return Request Acknowledgement',
                    'audience' => 'Customer',
                    'trigger' => 'Queued when customer submits a return request',
                    'subject' => 'Return request received - RET-2026-089',
                    'summary' => 'Displays Return ID, reason, customer comments, and next pickup/inspection steps.',
                ],
                [
                    'key' => 'return_status_updated',
                    'name' => 'Return Status & Refund Update',
                    'audience' => 'Customer',
                    'trigger' => 'Queued when admin updates status or Cashfree/Razorpay settles refund',
                    'subject' => 'Return update - RET-2026-089 is REFUND PROCESSED',
                    'summary' => 'Status badge, team remarks, and exact refunded amount.',
                ],
            ],
            'Product Subscriptions (AutoPay)' => [
                [
                    'key' => 'product_sub_activated',
                    'name' => 'Product AutoPay Activated',
                    'audience' => 'Customer',
                    'trigger' => 'Queued when Cashfree eMandate activates (cycles scheduled next month)',
                    'subject' => 'AutoPay Activated: NutriBuddy Brain Booster Gummies (PSUB_ABC123)',
                    'summary' => 'Confirms ₹1 auth reversal, recurring monthly price, and first scheduled charge date.',
                ],
                [
                    'key' => 'product_sub_payment_failed',
                    'name' => 'Product AutoPay Debit Failed',
                    'audience' => 'Customer',
                    'trigger' => 'Queued via webhook when monthly AutoPay collection fails',
                    'subject' => 'Action Required: AutoPay Payment Failed (PSUB_ABC123)',
                    'summary' => 'Displays gateway decline reason and direct button to manage subscription.',
                ],
                [
                    'key' => 'product_sub_status',
                    'name' => 'Product AutoPay Status Changed',
                    'audience' => 'Customer',
                    'trigger' => 'Queued on Paused, Resumed, Cancelled, or Completed transitions',
                    'subject' => 'Subscription Paused: NutriBuddy Brain Booster Gummies (PSUB_ABC123)',
                    'summary' => 'Shows new mandate status, cycles delivered, and next charge date (if active).',
                ],
            ],
            'Diet Subscriptions & Nutrition' => [
                [
                    'key' => 'diet_activated',
                    'name' => 'Diet Plan Activated',
                    'audience' => 'Customer',
                    'trigger' => 'Queued when pediatric diet plan payment activates',
                    'subject' => 'Your NutriBuddy NutriBuddy Pro Plus Subscription is Active! 🥗',
                    'summary' => 'Welcomes parent and explains nutritionist chart review timeline.',
                ],
                [
                    'key' => 'diet_chart_approved',
                    'name' => 'Diet Chart Approved & Released',
                    'audience' => 'Customer',
                    'trigger' => 'Queued when nutritionist/admin approves child diet chart',
                    'subject' => 'Great News! Aarav’s Personalized Diet Chart is Ready! 📑🥗',
                    'summary' => 'Direct button to view and download child’s personalized meal plan.',
                ],
                [
                    'key' => 'diet_renewal_success',
                    'name' => 'Diet AutoPay Renewal Success',
                    'audience' => 'Customer',
                    'trigger' => 'Queued on successful recurring Diet AutoPay charge',
                    'subject' => 'Subscription Renewed: Your NutriBuddy NutriBuddy Pro Plus is Active 🔄',
                    'summary' => 'Renewal payment receipt & next billing window.',
                ],
                [
                    'key' => 'diet_payment_failed',
                    'name' => 'Diet AutoPay Payment Failed',
                    'audience' => 'Customer',
                    'trigger' => 'Queued when recurring Diet AutoPay debit fails',
                    'subject' => 'Action Required: Payment Failed for Your NutriBuddy NutriBuddy Pro Plus ⚠️',
                    'summary' => 'Gateway error note and retry instructions.',
                ],
                [
                    'key' => 'diet_cancelled',
                    'name' => 'Diet Subscription Cancelled',
                    'audience' => 'Customer',
                    'trigger' => 'Queued on manual cancellation or Cashfree cancellation webhook',
                    'subject' => 'Your NutriBuddy NutriBuddy Pro Plus Subscription Was Cancelled',
                    'summary' => 'Confirms mandate cancellation cleanly.',
                ],
                [
                    'key' => 'diet_expiring',
                    'name' => 'Diet Plan Expiring Reminder (3 Days)',
                    'audience' => 'Customer',
                    'trigger' => 'Scheduled daily 09:00 (`diet:notify-expiring`) 3 days before expiry',
                    'subject' => 'Reminder: Your NutriBuddy NutriBuddy Pro Plus Expires in 3 Days ⏳',
                    'summary' => 'Renewal CTA to continue nutritionist guidance without interruption.',
                ],
            ],
            'Inventory Operations' => [
                [
                    'key' => 'low_stock_admin',
                    'name' => 'Low Stock Admin Warning',
                    'audience' => 'Admin',
                    'trigger' => 'Queued automatically once per 24h when SKU stock drops <= threshold',
                    'subject' => '⚠️ Low Stock Alert: NutriBuddy Brain Booster Gummies (Red Grape / 30 Gummies) is running low',
                    'summary' => 'Displays SKU, remaining units vs threshold, and Admin Restock shortcut.',
                ],
            ],
        ];
    }
}
