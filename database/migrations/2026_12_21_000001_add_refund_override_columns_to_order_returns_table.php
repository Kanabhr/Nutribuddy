<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_returns', function (Blueprint $table) {
            if (! Schema::hasColumn('order_returns', 'refund_override_amount')) {
                $table->decimal('refund_override_amount', 10, 2)->nullable()->after('refund_amount');
            }
            if (! Schema::hasColumn('order_returns', 'refund_override_reason')) {
                $table->text('refund_override_reason')->nullable()->after('refund_override_amount');
            }
            if (! Schema::hasColumn('order_returns', 'refund_override_requested_by')) {
                $table->unsignedBigInteger('refund_override_requested_by')->nullable()->after('refund_override_reason')->index();
            }
            if (! Schema::hasColumn('order_returns', 'refund_override_requested_at')) {
                $table->timestamp('refund_override_requested_at')->nullable()->after('refund_override_requested_by');
            }
            if (! Schema::hasColumn('order_returns', 'refund_override_approved_by')) {
                $table->unsignedBigInteger('refund_override_approved_by')->nullable()->after('refund_override_requested_at')->index();
            }
            if (! Schema::hasColumn('order_returns', 'refund_override_approved_at')) {
                $table->timestamp('refund_override_approved_at')->nullable()->after('refund_override_approved_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('order_returns', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('order_returns', 'refund_override_approved_at') ? 'refund_override_approved_at' : null,
                Schema::hasColumn('order_returns', 'refund_override_approved_by') ? 'refund_override_approved_by' : null,
                Schema::hasColumn('order_returns', 'refund_override_requested_at') ? 'refund_override_requested_at' : null,
                Schema::hasColumn('order_returns', 'refund_override_requested_by') ? 'refund_override_requested_by' : null,
                Schema::hasColumn('order_returns', 'refund_override_reason') ? 'refund_override_reason' : null,
                Schema::hasColumn('order_returns', 'refund_override_amount') ? 'refund_override_amount' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
