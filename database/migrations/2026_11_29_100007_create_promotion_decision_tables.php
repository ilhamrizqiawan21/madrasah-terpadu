<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U-15: wali kelas memutuskan kenaikan kelas/kelulusan; admin membuka periode per tahun ajaran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotion_rounds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('academic_year_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('opened_by')->constrained('users');
            $table->timestamp('opened_at');
            $table->timestamps();
        });

        Schema::create('promotion_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('classroom_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users');
            $table->timestamp('reopened_at')->nullable();
            $table->string('reopen_reason', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('promotion_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->string('decision', 20); // promote|retain|graduate|not_graduate
            $table->string('note', 300)->nullable();
            $table->foreignId('decided_by')->constrained('users');
            $table->timestamp('decided_at');
            $table->timestamps();
            $table->unique(['student_id', 'academic_year_id']);
            $table->index(['classroom_id', 'decision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_decisions');
        Schema::dropIfExists('promotion_submissions');
        Schema::dropIfExists('promotion_rounds');
    }
};
