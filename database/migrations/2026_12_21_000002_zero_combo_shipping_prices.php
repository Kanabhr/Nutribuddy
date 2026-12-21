<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('products')
            ->where('is_combo', true)
            ->update(['shipping_price' => 0]);
    }

    public function down(): void
    {
        // Intentional one-way data normalization: combo shipping is governed by store-wide rules.
    }
};
