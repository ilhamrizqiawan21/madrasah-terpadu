<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-062: prestasi dan catatan konseling tidak lagi dihapus permanen, tetapi diarsipkan dengan
 * alasan. Data tetap tersimpan untuk penelusuran di kemudian hari.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['student_achievements', 'counseling_sessions'] as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->timestamp('archived_at')->nullable()->index();
                $t->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
                $t->string('archive_reason', 500)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['student_achievements', 'counseling_sessions'] as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->dropConstrainedForeignId('archived_by');
                $t->dropColumn(['archived_at', 'archive_reason']);
            });
        }
    }
};
