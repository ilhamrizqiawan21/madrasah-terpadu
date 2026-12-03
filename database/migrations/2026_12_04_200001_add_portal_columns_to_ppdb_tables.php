<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom portal pendaftar PPDB (ADR-052): status verifikasi berkas, jadwal & pengumuman gelombang,
 * serta konfirmasi daftar ulang pendaftar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ppdb_applicant_documents', function (Blueprint $table): void {
            $table->string('status', 20)->default('pending')->after('size');
            $table->text('review_note')->nullable()->after('status');
            $table->foreignId('reviewed_by')->nullable()->after('review_note')->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable()->after('reviewed_by');
        });

        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->date('verification_deadline')->nullable()->after('closes_on');
            $table->string('test_schedule', 255)->nullable()->after('verification_deadline');
            $table->date('announcement_on')->nullable()->after('test_schedule');
            $table->string('contact', 150)->nullable()->after('announcement_on');
            $table->dateTime('announced_at')->nullable()->after('contact');
            $table->boolean('show_scores')->default(false)->after('announced_at');
            $table->date('reregistration_deadline')->nullable()->after('show_scores');
        });

        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->dateTime('reregistered_at')->nullable()->after('converted_at');
        });
    }

    public function down(): void
    {
        Schema::table('ppdb_applicants', function (Blueprint $table): void {
            $table->dropColumn('reregistered_at');
        });

        Schema::table('ppdb_waves', function (Blueprint $table): void {
            $table->dropColumn([
                'verification_deadline',
                'test_schedule',
                'announcement_on',
                'contact',
                'announced_at',
                'show_scores',
                'reregistration_deadline',
            ]);
        });

        Schema::table('ppdb_applicant_documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['status', 'review_note', 'reviewed_at']);
        });
    }
};
