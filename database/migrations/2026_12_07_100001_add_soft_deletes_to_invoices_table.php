<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->index(['student_id', 'fee_type_id', 'period'], 'invoices_student_fee_period_idx');
            $table->dropUnique('invoices_student_fee_period_unique');
            $table->softDeletes();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('delete_reason')->nullable();
            $table->date('active_period')
                ->virtualAs('CASE WHEN deleted_at IS NULL THEN period ELSE NULL END')
                ->nullable();
            $table->unique(['student_id', 'fee_type_id', 'active_period'], 'invoices_student_fee_active_period_unique');
            $table->index('deleted_at', 'invoices_deleted_at_idx');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropIndex('invoices_deleted_at_idx');
            $table->dropUnique('invoices_student_fee_active_period_unique');
            $table->dropColumn('active_period');
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropColumn(['deleted_at', 'delete_reason']);
            $table->unique(['student_id', 'fee_type_id', 'period'], 'invoices_student_fee_period_unique');
            $table->dropIndex('invoices_student_fee_period_idx');
        });
    }
};
