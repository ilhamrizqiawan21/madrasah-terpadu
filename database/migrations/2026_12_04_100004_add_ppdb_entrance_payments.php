<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->foreignId('ppdb_entrance_bill_id')->nullable()->constrained('ppdb_entrance_bills')->restrictOnDelete();
        });
        Schema::table('ppdb_entrance_bills', function (Blueprint $table): void {
            $table->foreignId('cash_entry_id')->nullable()->unique()->constrained('cash_entries')->restrictOnDelete();
            $table->foreignId('payment_order_id')->nullable()->unique()->constrained('payment_orders')->restrictOnDelete();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('late_approved_at')->nullable();
            $table->foreignId('late_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('late_approval_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_entrance_bills', function (Blueprint $table): void {
            foreach (['cash_entry_id', 'payment_order_id', 'paid_by', 'late_approved_by'] as $column) {
                $table->dropConstrainedForeignId($column);
            }
            $table->dropColumn(['late_approved_at', 'late_approval_reason']);
        });
        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('ppdb_entrance_bill_id');
        });
    }
};
