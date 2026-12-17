<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * DATABASE_RULES note:
 * - Reason: Allow Admin to mark specific Coupons as featured so Product Detail Pages only advertise featured coupons.
 * - Table changed: `coupons` gets boolean `is_featured` (default false) + index `coupons_active_featured_idx`.
 * - Rollback limits: `down()` drops the index and column cleanly.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('coupons')) {
            Schema::table('coupons', function (Blueprint $table) {
                if (! Schema::hasColumn('coupons', 'is_featured')) {
                    $table->boolean('is_featured')->default(false)->after('is_active');
                }
                if (! Schema::hasIndex('coupons', 'coupons_active_featured_idx')) {
                    $table->index(['is_active', 'is_featured'], 'coupons_active_featured_idx');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('coupons')) {
            Schema::table('coupons', function (Blueprint $table) {
                if (Schema::hasIndex('coupons', 'coupons_active_featured_idx')) {
                    $table->dropIndex('coupons_active_featured_idx');
                }
                if (Schema::hasColumn('coupons', 'is_featured')) {
                    $table->dropColumn('is_featured');
                }
            });
        }
    }
};
