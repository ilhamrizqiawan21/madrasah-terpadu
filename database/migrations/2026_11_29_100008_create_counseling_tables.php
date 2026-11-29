<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan konseling BK (rahasia: BK + kepala) dan surat panggilan orang tua.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counseling_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained();
            $table->foreignId('counselor_id')->constrained('users');
            $table->date('session_date');
            $table->string('kind', 20); // individual|group|guardian|home_visit
            $table->string('category', 20); // personal|social|study|career|discipline
            $table->string('problem', 1000);
            $table->string('action', 1000);
            $table->string('follow_up', 500)->nullable();
            $table->date('follow_up_on')->nullable();
            $table->string('status', 10)->default('open'); // open|closed
            $table->timestamps();
            $table->index(['student_id', 'session_date']);
        });

        Schema::create('guardian_summons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('discipline_followup_id')->nullable()->constrained()->nullOnDelete();
            $table->string('letter_number', 40)->unique();
            $table->string('subject', 200);
            $table->dateTime('meeting_at');
            $table->string('place', 150);
            $table->string('note', 500)->nullable();
            $table->foreignId('issued_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guardian_summons');
        Schema::dropIfExists('counseling_sessions');
    }
};
