<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * DATABASE_RULES note:
 * - Reason: Enable idempotent WhatsApp lifecycle notifications & deduplication across Returns,
 *   Product Subscriptions, Diet Subscriptions, and Stock-Conflict Auto-Refunds alongside
 *   shared-hosting MySQL query indexes.
 * - Tables changed:
 *   - `notification_logs`: `order_id` made nullable; adds nullable `entity_type`, `entity_id`, and
 *     composite unique index `notif_entity_log_unique`. Backfills existing order rows safely.
 *   - `product_subscriptions`, `product_subscription_intents`, `diet_subscriptions`: additive lookup indexes.
 * - New table:
 *   - `whatsapp_campaign_templates`: editable extended AiSensy WhatsApp campaigns (all seeded disabled).
 * - Rollback limits: `down()` drops added table/indexes/columns cleanly.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notification_logs')) {
            Schema::table('notification_logs', function (Blueprint $table) {
                $table->dropForeign(['order_id']);
            });

            Schema::table('notification_logs', function (Blueprint $table) {
                $table->unsignedBigInteger('order_id')->nullable()->change();
                if (! Schema::hasColumn('notification_logs', 'entity_type')) {
                    $table->string('entity_type', 40)->nullable()->after('order_id');
                }
                if (! Schema::hasColumn('notification_logs', 'entity_id')) {
                    $table->unsignedBigInteger('entity_id')->nullable()->after('entity_type');
                }
            });

            Schema::table('notification_logs', function (Blueprint $table) {
                $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
                if (! Schema::hasIndex('notification_logs', 'notif_entity_log_unique')) {
                    $table->unique(['entity_type', 'entity_id', 'event', 'channel', 'dedupe_key'], 'notif_entity_log_unique');
                }
            });

            DB::table('notification_logs')
                ->whereNotNull('order_id')
                ->whereNull('entity_type')
                ->update([
                    'entity_type' => 'order',
                    'entity_id' => DB::raw('order_id'),
                ]);
        }

        if (! Schema::hasTable('whatsapp_campaign_templates')) {
            Schema::create('whatsapp_campaign_templates', function (Blueprint $table) {
                $table->id();
                $table->string('event', 60)->unique();
                $table->string('group_name', 50);
                $table->string('label', 120);
                $table->string('description', 255)->nullable();
                $table->boolean('enabled')->default(false);
                $table->string('campaign_name', 100)->nullable();
                $table->json('template_params')->nullable();
                $table->text('sample_message')->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        $this->seedWhatsappCampaigns();

        if (Schema::hasTable('product_subscriptions')) {
            Schema::table('product_subscriptions', function (Blueprint $table) {
                if (! Schema::hasIndex('product_subscriptions', 'psub_cf_sub_id_idx')) {
                    $table->index(['cashfree_subscription_id'], 'psub_cf_sub_id_idx');
                }
                if (! Schema::hasIndex('product_subscriptions', 'psub_user_status_idx')) {
                    $table->index(['user_id', 'status'], 'psub_user_status_idx');
                }
            });
        }

        if (Schema::hasTable('product_subscription_intents')) {
            Schema::table('product_subscription_intents', function (Blueprint $table) {
                if (! Schema::hasIndex('product_subscription_intents', 'psub_intent_status_created_idx')) {
                    $table->index(['status', 'created_at'], 'psub_intent_status_created_idx');
                }
            });
        }

        if (Schema::hasTable('diet_subscriptions')) {
            Schema::table('diet_subscriptions', function (Blueprint $table) {
                if (! Schema::hasIndex('diet_subscriptions', 'dsub_status_expires_idx')) {
                    $table->index(['status', 'expires_at'], 'dsub_status_expires_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('diet_subscriptions') && Schema::hasIndex('diet_subscriptions', 'dsub_status_expires_idx')) {
            Schema::table('diet_subscriptions', fn (Blueprint $table) => $table->dropIndex('dsub_status_expires_idx'));
        }

        if (Schema::hasTable('product_subscription_intents') && Schema::hasIndex('product_subscription_intents', 'psub_intent_status_created_idx')) {
            Schema::table('product_subscription_intents', fn (Blueprint $table) => $table->dropIndex('psub_intent_status_created_idx'));
        }

        if (Schema::hasTable('product_subscriptions')) {
            Schema::table('product_subscriptions', function (Blueprint $table) {
                if (Schema::hasIndex('product_subscriptions', 'psub_user_status_idx')) {
                    $table->dropIndex('psub_user_status_idx');
                }
                if (Schema::hasIndex('product_subscriptions', 'psub_cf_sub_id_idx')) {
                    $table->dropIndex('psub_cf_sub_id_idx');
                }
            });
        }

        Schema::dropIfExists('whatsapp_campaign_templates');

        if (Schema::hasTable('notification_logs')) {
            if (Schema::hasIndex('notification_logs', 'notif_entity_log_unique')) {
                Schema::table('notification_logs', fn (Blueprint $table) => $table->dropUnique('notif_entity_log_unique'));
            }
            Schema::table('notification_logs', function (Blueprint $table) {
                if (Schema::hasColumn('notification_logs', 'entity_id')) {
                    $table->dropColumn('entity_id');
                }
                if (Schema::hasColumn('notification_logs', 'entity_type')) {
                    $table->dropColumn('entity_type');
                }
            });
        }
    }

    private function seedWhatsappCampaigns(): void
    {
        $now = now();
        $rows = [
            [
                'event' => 'order_stock_conflict_refund',
                'group_name' => 'Orders & Stock Recovery',
                'label' => 'Stock Conflict Auto-Refund Initiated',
                'description' => 'Sent when online payment succeeded right as stock ran out and an automatic full refund was initiated.',
                'template_params' => ['customer_name', 'reference_number', 'refund_amount'],
                'sample_message' => "Hi {{1}}, we're sorry — the item in payment ref {{2}} just sold out before confirmation. A full automatic refund of {{3}} has been initiated and will reflect in 3–5 business days. — Team NutriBuddy",
            ],
            [
                'event' => 'return_approved',
                'group_name' => 'Returns & Refunds',
                'label' => 'Return Request Approved / Pickup Scheduled',
                'description' => 'Sent when admin approves a return request or schedules courier pickup.',
                'template_params' => ['customer_name', 'return_number', 'order_number'],
                'sample_message' => "Hi {{1}}, your return request {{2}} for order {{3}} has been approved. Pickup details will follow shortly. — Team NutriBuddy",
            ],
            [
                'event' => 'return_rejected',
                'group_name' => 'Returns & Refunds',
                'label' => 'Return Request Rejected',
                'description' => 'Sent when admin declines a return request.',
                'template_params' => ['customer_name', 'return_number', 'order_number'],
                'sample_message' => "Hi {{1}}, your return request {{2}} for order {{3}} could not be approved. Please check your account or email for details. — Team NutriBuddy",
            ],
            [
                'event' => 'return_refund_completed',
                'group_name' => 'Returns & Refunds',
                'label' => 'Return Refund Completed',
                'description' => 'Sent when gateway refund settles into customer account (`completed`).',
                'template_params' => ['customer_name', 'return_number', 'refund_amount'],
                'sample_message' => "Hi {{1}}, your refund of {{3}} for return {{2}} has been completed! Thank you for choosing NutriBuddy.",
            ],
            [
                'event' => 'product_sub_activated',
                'group_name' => 'Product Subscriptions',
                'label' => 'AutoPay Subscription Activated',
                'description' => 'Sent when a product AutoPay mandate is authorized and first monthly billing is scheduled.',
                'template_params' => ['customer_name', 'product_name', 'next_billing_date', 'billing_amount'],
                'sample_message' => "Hi {{1}}, your NutriBuddy AutoPay for {{2}} is active! First delivery charge ({{4}}) is scheduled on {{3}}. — Team NutriBuddy",
            ],
            [
                'event' => 'product_sub_payment_failed',
                'group_name' => 'Product Subscriptions',
                'label' => 'Product Subscription Debit Failed',
                'description' => 'Sent when a monthly product AutoPay debit fails at the bank/UPI gateway.',
                'template_params' => ['customer_name', 'product_name', 'failure_reason', 'portal_link'],
                'sample_message' => "Hi {{1}}, the AutoPay renewal for {{2}} failed ({{3}}). Please review your mandate here: {{4}} — Team NutriBuddy",
            ],
            [
                'event' => 'product_sub_status_changed',
                'group_name' => 'Product Subscriptions',
                'label' => 'Product Subscription Paused / Resumed / Cancelled / Completed',
                'description' => 'Sent when a product subscription status changes.',
                'template_params' => ['customer_name', 'product_name', 'new_status'],
                'sample_message' => "Hi {{1}}, your NutriBuddy AutoPay subscription for {{2}} is now {{3}}. — Team NutriBuddy",
            ],
            [
                'event' => 'diet_sub_activated',
                'group_name' => 'Diet Subscriptions',
                'label' => 'Diet Plan Activated',
                'description' => 'Sent when a pediatric diet subscription is activated.',
                'template_params' => ['customer_name', 'plan_name', 'child_name'],
                'sample_message' => "Hi {{1}}, welcome to {{2}}! Our nutrition team is now reviewing {{3}}'s profile to craft a personalized diet chart. — Team NutriBuddy",
            ],
            [
                'event' => 'diet_chart_approved',
                'group_name' => 'Diet Subscriptions',
                'label' => 'Diet Chart Approved & Ready',
                'description' => 'Sent when the nutritionist approves and releases a personalized diet chart.',
                'template_params' => ['customer_name', 'child_name', 'portal_link'],
                'sample_message' => "Hi {{1}}, great news! {{2}}'s personalized diet chart is approved and ready to view here: {{3}} — Team NutriBuddy",
            ],
            [
                'event' => 'diet_sub_payment_failed',
                'group_name' => 'Diet Subscriptions',
                'label' => 'Diet AutoPay Payment Failed',
                'description' => 'Sent when a recurring diet subscription AutoPay debit fails.',
                'template_params' => ['customer_name', 'plan_name', 'portal_link'],
                'sample_message' => "Hi {{1}}, your recurring payment for {{2}} did not go through. Please update your payment method here: {{3}} — Team NutriBuddy",
            ],
            [
                'event' => 'diet_sub_expiring',
                'group_name' => 'Diet Subscriptions',
                'label' => 'Diet Plan Expiring Soon (3-Day Reminder)',
                'description' => 'Sent 3 days before a non-renewing diet plan expires.',
                'template_params' => ['customer_name', 'plan_name', 'days_remaining'],
                'sample_message' => "Hi {{1}}, reminder that your {{2}} expires in {{3}} days. Renew anytime on NutriBuddy to continue uninterrupted pediatric care!",
            ],
        ];

        foreach ($rows as $row) {
            DB::table('whatsapp_campaign_templates')->insertOrIgnore([
                'event' => $row['event'],
                'group_name' => $row['group_name'],
                'label' => $row['label'],
                'description' => $row['description'],
                'enabled' => false,
                'campaign_name' => null,
                'template_params' => json_encode($row['template_params']),
                'sample_message' => $row['sample_message'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
