<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // U-16 / T-1704: team teaching. Semua guru sel (termasuk guru utama di lesson_schedules.teacher_id).
        Schema::create('lesson_schedule_teachers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lesson_schedule_id')->constrained('lesson_schedules')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // Disalin dari sel agar cek bentrok guru cukup satu indeks.
            $table->unsignedTinyInteger('weekday');
            $table->foreignId('lesson_period_id')->constrained('lesson_periods')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['lesson_schedule_id', 'user_id']);
            $table->index(['user_id', 'weekday', 'lesson_period_id']);
        });

        DB::table('lesson_schedules')->orderBy('id')->chunkById(500, function ($rows): void {
            DB::table('lesson_schedule_teachers')->insert($rows->map(fn (object $r): array => [
                'lesson_schedule_id' => $r->id, 'user_id' => $r->teacher_id, 'weekday' => $r->weekday,
                'lesson_period_id' => $r->lesson_period_id, 'created_at' => now(), 'updated_at' => now(),
            ])->all());
        });

        Schema::table('lesson_schedules', function (Blueprint $table): void {
            $table->index(['room_id', 'weekday', 'lesson_period_id']);
        });
    }

    public function down(): void
    {
        // MySQL membuang indeks FK room_id bawaan setelah indeks gabungan dibuat; kembalikan dulu sebelum membuang.
        Schema::table('lesson_schedules', function (Blueprint $table): void {
            $table->index('room_id');
        });
        Schema::table('lesson_schedules', function (Blueprint $table): void {
            $table->dropIndex(['room_id', 'weekday', 'lesson_period_id']);
        });
        Schema::dropIfExists('lesson_schedule_teachers');
    }
};
