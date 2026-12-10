<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-081: tugas bisa dihitung sebagai sumatif rapor. Tugas lama tetap tidak dihitung (bawaan false).
        Schema::table('assignments', function (Blueprint $table): void {
            $table->boolean('count_in_report')->default(false)->after('attachment_path');
            $table->foreignId('report_scope_id')->nullable()->after('count_in_report')->constrained('assessment_scopes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assignments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('report_scope_id');
            $table->dropColumn('count_in_report');
        });
    }
};
