<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Add `checkout_intent_id` to `payments` and composite reconciliation indexes.
 *
 * Reason:
 * - Enable automatic gateway refunds for `CheckoutIntent` rows that fail due to `stock_conflict`
 *   after payment capture (where no `Order` row exists yet).
 * - Speed up scheduled gateway reconciliation and webhook pruning without full-table scans.
 *
 * Affected tables & columns:
 * - `payments`: nullable `checkout_intent_id`, composite index `payments_provider_type_status_idx`.
 * - `checkout_intents`: composite index `checkout_intents_status_updated_idx`, index `checkout_intents_expires_idx`.
 * - `orders`: composite index `orders_status_payment_created_idx`.
 * - `webhook_events`: index `webhook_events_created_idx`.
 *
 * Data impact:
 * - Additive nullable column and indexes only; safe on populated tables.
 *
 * Rollback limits & manual production steps:
 * - `down()` drops added foreign key/column and indexes cleanly.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                if (! Schema::hasColumn('payments', 'checkout_intent_id')) {
                    $table->foreignId('checkout_intent_id')
                        ->nullable()
                        ->after('order_return_id')
                        ->constrained('checkout_intents')
                        ->nullOnDelete();
                }

                if (! Schema::hasIndex('payments', 'payments_provider_type_status_idx')) {
                    $table->index(['provider', 'transaction_type', 'status', 'created_at'], 'payments_provider_type_status_idx');
                }
            });
        }

        if (Schema::hasTable('checkout_intents')) {
            Schema::table('checkout_intents', function (Blueprint $table) {
                if (! Schema::hasIndex('checkout_intents', 'checkout_intents_status_updated_idx')) {
                    $table->index(['status', 'updated_at'], 'checkout_intents_status_updated_idx');
                }
                if (! Schema::hasIndex('checkout_intents', 'checkout_intents_expires_idx')) {
                    $table->index(['expires_at'], 'checkout_intents_expires_idx');
                }
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (! Schema::hasIndex('orders', 'orders_status_payment_created_idx')) {
                    $table->index(['status', 'payment_status', 'created_at'], 'orders_status_payment_created_idx');
                }
            });
        }

        if (Schema::hasTable('webhook_events')) {
            Schema::table('webhook_events', function (Blueprint $table) {
                if (! Schema::hasIndex('webhook_events', 'webhook_events_created_idx')) {
                    $table->index(['created_at'], 'webhook_events_created_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('webhook_events') && Schema::hasIndex('webhook_events', 'webhook_events_created_idx')) {
            Schema::table('webhook_events', function (Blueprint $table) {
                $table->dropIndex('webhook_events_created_idx');
            });
        }

        if (Schema::hasTable('orders') && Schema::hasIndex('orders', 'orders_status_payment_created_idx')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropIndex('orders_status_payment_created_idx');
            });
        }

        if (Schema::hasTable('checkout_intents')) {
            Schema::table('checkout_intents', function (Blueprint $table) {
                if (Schema::hasIndex('checkout_intents', 'checkout_intents_status_updated_idx')) {
                    $table->dropIndex('checkout_intents_status_updated_idx');
                }
                if (Schema::hasIndex('checkout_intents', 'checkout_intents_expires_idx')) {
                    $table->dropIndex('checkout_intents_expires_idx');
                }
            });
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                if (Schema::hasIndex('payments', 'payments_provider_type_status_idx')) {
                    $table->dropIndex('payments_provider_type_status_idx');
                }
                if (Schema::hasColumn('payments', 'checkout_intent_id')) {
                    $table->dropConstrainedForeignId('checkout_intent_id');
                }
            });
        }
    }
};
