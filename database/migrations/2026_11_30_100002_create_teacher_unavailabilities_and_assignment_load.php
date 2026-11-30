<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // U-16 / T-1702: jam ketika guru tidak bisa mengajar (dipakai sebagai peringatan, bukan penolakan).
        Schema::create('teacher_unavailabilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->foreignId('lesson_period_id')->constrained('lesson_periods')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'weekday', 'lesson_period_id'], 'teacher_unavailabilities_unique');
            $table->index(['unit_id', 'weekday']);
        });

        // T-1703: target jam pelajaran per minggu untuk penugasan (null = tidak diperiksa).
        Schema::table('teaching_assignments', function (Blueprint $table): void {
            $table->unsignedTinyInteger('periods_per_week')->nullable()->after('academic_year_id');
        });
    }

    public function down(): void
    {
        Schema::table('teaching_assignments', function (Blueprint $table): void {
            $table->dropColumn('periods_per_week');
        });
        Schema::dropIfExists('teacher_unavailabilities');
    }
};
