<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_entrance_bills', function (Blueprint $table): void {
            $table->index('ppdb_applicant_id', 'ppdb_entrance_bills_applicant_idx');
            $table->dropUnique(['ppdb_applicant_id']);
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('void_reason')->nullable();
            $table->unsignedBigInteger('active_applicant_id')
                ->virtualAs('CASE WHEN voided_at IS NULL THEN ppdb_applicant_id ELSE NULL END')
                ->nullable();
            $table->unique('active_applicant_id', 'ppdb_entrance_bills_active_applicant_unique');
            $table->index(['ppdb_applicant_id', 'voided_at'], 'ppdb_entrance_bills_applicant_voided_idx');
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_entrance_bills', function (Blueprint $table): void {
            $table->dropIndex('ppdb_entrance_bills_applicant_voided_idx');
            $table->dropUnique('ppdb_entrance_bills_active_applicant_unique');
            $table->dropColumn('active_applicant_id');
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['voided_at', 'void_reason']);
            $table->unique('ppdb_applicant_id');
            $table->dropIndex('ppdb_entrance_bills_applicant_idx');
        });
    }
};
