<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-Rapor mengikuti alur rapor-sts (ADR-043 amandemen 2026-12-01):
 * KKTP bawaan per mapel per tingkat (diisi operator, dipakai saat guru menambah lingkup materi)
 * dan pilihan bagian yang tampil di rapor cetak.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_kktp_defaults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->string('grade', 10);
            $table->unsignedTinyInteger('kktp');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['subject_id', 'grade']);
        });

        Schema::table('report_print_settings', function (Blueprint $table): void {
            $table->string('score_label', 40)->nullable()->after('title');
            $table->boolean('show_competency')->default(true)->after('paper');
            $table->boolean('show_attendance')->default(true)->after('show_competency');
            $table->boolean('show_homeroom_note')->default(true)->after('show_attendance');
            $table->boolean('show_extracurricular')->default(true)->after('show_parent_response');
            $table->boolean('show_achievement')->default(true)->after('show_extracurricular');
            $table->boolean('show_total_row')->default(false)->after('show_achievement');
        });
    }

    public function down(): void
    {
        Schema::table('report_print_settings', function (Blueprint $table): void {
            $table->dropColumn(['score_label', 'show_competency', 'show_attendance', 'show_homeroom_note', 'show_extracurricular', 'show_achievement', 'show_total_row']);
        });

        Schema::dropIfExists('report_kktp_defaults');
    }
};
