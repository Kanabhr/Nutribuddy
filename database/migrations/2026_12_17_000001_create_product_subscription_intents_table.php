<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Create `product_subscription_intents` table.
 *
 * Reason:
 * - Isolate pre-authorization Product Subscribe & Save checkout attempts from `product_subscriptions`
 *   so failed, abandoned, `INITIALIZED`, `PENDING`, or `BANK_APPROVAL_PENDING` checkouts never pollute
 *   the active/historical `product_subscriptions` table.
 *
 * Affected tables & columns:
 * - New table `product_subscription_intents`.
 *
 * Data impact:
 * - Additive only; existing `product_subscriptions` rows are untouched.
 *
 * Rollback limits & manual production steps:
 * - `down()` drops `product_subscription_intents`. Run `php artisan migrate` manually per `.ai/DATABASE_RULES.md`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_subscription_intents')) {
            return;
        }

        Schema::create('product_subscription_intents', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 120)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('product_subscription_plans')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('address_id')->nullable()->constrained('customer_addresses')->nullOnDelete();
            $table->foreignId('billing_address_id')->nullable()->constrained('customer_addresses')->nullOnDelete();
            $table->string('cf_sub_reference', 80)->unique();
            $table->string('cashfree_subscription_id', 120)->nullable()->index();
            $table->string('cashfree_plan_id', 120)->nullable();
            $table->string('subscription_session_id', 255)->nullable();
            $table->string('payment_session_id', 255)->nullable();
            $table->text('auth_url')->nullable();
            $table->string('status', 40)->default('initiated')->index();
            $table->string('gateway_status', 60)->nullable();
            $table->text('failure_reason')->nullable();
            $table->decimal('month_1_price', 10, 2);
            $table->decimal('recurring_price', 10, 2);
            $table->json('payload_snapshot');
            $table->foreignId('product_subscription_id')->nullable()->constrained('product_subscriptions')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'updated_at'], 'psi_status_updated_idx');
            $table->index(['user_id', 'status'], 'psi_user_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_subscription_intents');
    }
};
