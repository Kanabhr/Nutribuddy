<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_subscriptions', function (Blueprint $table) {
            if (! Schema::hasColumn('product_subscriptions', 'customer_gstin')) {
                $table->string('customer_gstin', 15)
                    ->nullable()
                    ->after('billing_address');
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_subscriptions', function (Blueprint $table) {
            if (Schema::hasColumn('product_subscriptions', 'customer_gstin')) {
                $table->dropColumn('customer_gstin');
            }
        });
    }
};
