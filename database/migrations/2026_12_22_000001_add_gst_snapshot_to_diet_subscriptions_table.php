<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** GST rate and customer state at purchase, so a later settings change never rewrites an issued invoice. */
    public function up(): void
    {
        Schema::table('diet_subscriptions', function (Blueprint $table) {
            if (! Schema::hasColumn('diet_subscriptions', 'gst_rate')) {
                $table->decimal('gst_rate', 5, 2)->nullable()->after('amount_paid');
            }
            if (! Schema::hasColumn('diet_subscriptions', 'gst_state')) {
                $table->string('gst_state', 100)->nullable()->after('gst_rate');
            }
        });
    }

    public function down(): void
    {
        Schema::table('diet_subscriptions', function (Blueprint $table) {
            $table->dropColumn(['gst_rate', 'gst_state']);
        });
    }
};
