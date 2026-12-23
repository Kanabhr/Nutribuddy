<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'invoice_issued_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->timestamp('invoice_issued_at')->nullable()->after('invoice_number');
            });
        }

        // One row per number series. Locking the row hands out numbers one at a time, without gaps.
        if (! Schema::hasTable('document_sequences')) {
            Schema::create('document_sequences', function (Blueprint $table) {
                $table->id();
                $table->string('prefix', 30)->unique();
                $table->unsignedBigInteger('last_number')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('credit_notes')) {
            Schema::create('credit_notes', function (Blueprint $table) {
                $table->id();
                $table->string('credit_note_number', 20)->unique();
                $table->foreignId('order_id')->constrained()->restrictOnDelete();
                $table->foreignId('order_return_id')->nullable()->constrained()->nullOnDelete();
                $table->string('source_key', 50)->unique();
                $table->string('invoice_number', 50);
                $table->decimal('amount', 12, 2);
                $table->decimal('taxable_value', 12, 2);
                $table->decimal('cgst', 12, 2)->default(0);
                $table->decimal('sgst', 12, 2)->default(0);
                $table->decimal('igst', 12, 2)->default(0);
                $table->json('tax_lines')->nullable();
                $table->string('reason')->nullable();
                $table->timestamp('issued_at')->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('document_sequences');
        if (Schema::hasColumn('orders', 'invoice_issued_at')) {
            Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('invoice_issued_at'));
        }
    }
};
