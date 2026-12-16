<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->foreignId('child_id')
                ->nullable()
                ->after('user_id')
                ->constrained('children')
                ->nullOnDelete();

            $table->index(['user_id', 'child_id']);
        });
    }

    public function down(): void
    {
        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'child_id']);
            $table->dropConstrainedForeignId('child_id');
        });
    }
};
