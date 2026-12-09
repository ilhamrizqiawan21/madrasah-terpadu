<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ADR-074: master tarif per JP dan sesi JP bertanggal (presensi, pengganti, lepas/ambil).
        Schema::create('jp_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->string('name', 80);
            $table->unsignedBigInteger('amount');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('teaching_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lesson_schedule_id')->nullable()->constrained('lesson_schedules')->nullOnDelete();
            $table->date('session_date');
            $table->foreignId('classroom_id')->constrained('classrooms')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignId('lesson_period_id')->constrained('lesson_periods')->restrictOnDelete();
            $table->foreignId('original_teacher_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('actual_teacher_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 12);
            $table->timestamp('released_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->unique(['lesson_schedule_id', 'session_date', 'original_teacher_id'], 'teaching_sessions_cell_date_teacher_unique');
            $table->index(['actual_teacher_id', 'session_date']);
            $table->index(['status', 'session_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teaching_sessions');
        Schema::dropIfExists('jp_rates');
    }
};
